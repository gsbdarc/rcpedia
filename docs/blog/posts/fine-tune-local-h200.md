---
date:
  created: 2026-12-08
categories:
    - LLM
authors:
    - nrapstin
description: "Run a full fine-tune of a 4-billion-parameter open model for several epochs on one Yen H200 GPU, with the training data kept on Stanford systems."
---


# Fine-Tuning a Local Model on One Yen H200

This guide fine-tunes Kev-4B, a 4-billion-parameter open model, on one H200 GPU on the Yens. The example task is reading SEC 8-K filings about executive changes and deciding what happened to the company's CEO: whether the CEO left, why, and whether the change was announced in advance. The model trains for three full passes over 54,000 filings labeled by a much larger hosted model. Once trained, you can run it on the Yens to label new filings.

Training runs on one of the two H200 GPUs on `yen-gpu4`. The two GPUs are not connected by NVLink, so splitting one job across both would not speed it up (see [Why One GPU](#why-one-gpu)). A single H200 has 141 GB of GPU memory, which is enough for this model.

Everything runs on Stanford systems. The model weights are downloaded once to scratch, the training data stays in your project directory, and no filing is sent to an outside service, so the same setup works for data whose license or data use agreement keeps it at Stanford.

<!-- more -->

Following this guide, you will set up:

- a Python environment for training, built in your project space, with the models and caches on scratch so they do not fill your home directory,
- a Slurm job that trains on one H200 for up to a day at a time and continues where it stopped if it reaches the time limit,
- a checkpoint from every epoch, scored on held-out filings, so you can see whether each extra pass over the data helped.

The example uses DARC's labeled filings. To train on your own task, keep the scripts and replace the three data files with your own labeled examples in the same format.

If you are new to fine-tuning, start with our earlier post, [Fine-Tuning Open Source Models](/blog/2025/11/07/fine-tuning-open-source-models/){target="_blank"}. It covers LoRA, data formats and when fine-tuning is worth it, using a cloud service for the training step. This guide runs the training on the Yens instead.

## The Task

When a public company's CEO changes, the company reports it in a Form 8-K under **Item 5.02**, the item for departures and appointments of directors and officers. Most Item 5.02 filings are about someone else, such as a new director, a CFO who retires, or a change in pay, and the ones about the CEO rarely say why the CEO left.

The model reads the Item 5.02 text of one filing and answers three questions with fixed answers:

1. **Status.** What happens to the CEO? There are eight options: not a CEO change, temporary leave, becomes executive chair, becomes non-executive chair, stays as a director only, takes another role at the company, leaves the company entirely, or an interim CEO steps aside.
2. **Why.** If the CEO is leaving, why, judging only from the filing? There are eight options: died, illness, pushed out over performance, dismissed over legal or policy violations, retired, new job, other, or no reason given.
3. **Future.** Was the change announced in advance? The answer is yes or no.

## System One Models

Both models in this guide are **System One** models. TypeSafe, which makes [**Jev**](https://docs.typesafe.ai/concepts/system-one){target="_blank"}, uses the name for models that return structured decisions for software to use, not text replies. You send one a document, called the **state**, and a set of questions with fixed answers. It returns a probability for every answer.

Each question has a type:

| Type | You give | The model returns | In this guide |
|---|---|---|---|
| Choice | a set of named options | a probability for each option | status, why |
| Noul | a yes-or-no question | the probability of yes | future |
| Score | ordered levels, lowest to highest | a probability for each level | not used |

For labeling research data, this is easier to work with than a chat model's replies. Every answer is one of your options, so you can save the results as a dataset with one row per filing, without reading or cleaning up free-text replies. The probabilities also show how sure the model is, so you can find the filings it is unsure of and check those by hand. A chat model is the better tool when you need text pulled out of a document, such as a name, a date or a dollar amount, or an explanation rather than a choice.

## The Data

The labels come from Jev, TypeSafe's hosted System One model, which answered the three questions for every Item 5.02 filing from 2004 to 2026, with a probability for each option. The model here trains on those probabilities, not only on Jev's top answer, so it also learns which filings are close calls.

The filings are split by year, so every test filing is later than anything the model trained on:

| File | Filings | Filing years | Used for |
|---|---|---|---|
| `train.jsonl` | 54,426 | 2004 to 2018 | training |
| `valid.jsonl` | 2,000 | 2019 to 2021 | choosing settings, such as how many epochs |
| `test1000.jsonl` | 1,000 | 2022 to 2026 | reporting the final score |

Most Item 5.02 filings are not about the CEO. To give the model enough CEO changes to learn from, half of the training filings are CEO changes. The test file also has more CEO changes than usual, and scoring weights its filings so the scores reflect the real mix.

The training job skips the longest filings, so each epoch trains on 52,757 of the 54,426.

Each line of the training files is one filing. `state` is the text the model reads, and each question lists its options in `criteria` and Jev's probability for each option in `target`:

```{ .json .no-copy title="One training record, shortened" }
{
  "state": "GETTY REALTY CORP /MD/\nForm 8-K filed 2015-11-06, Item 5.02\n\nOn November 4, 2015, Getty Realty Corp. ...",
  "questions": {
    "status": {
      "type": "choice",
      "instructions": "What happens to the company's chief executive officer, according to this filing?",
      "criteria": {
        "the CEO is not leaving the CEO position (the filing is about someone else)": null,
        "the CEO gives up the CEO title but stays at the company in another executive or advisory role": null,
        ...
      },
      "label": "the CEO gives up the CEO title but stays at the company in another executive or advisory role",
      "target": {
        "the CEO is not leaving the CEO position (the filing is about someone else)": 0.0,
        "the CEO gives up the CEO title but stays at the company in another executive or advisory role": 1.0,
        ...
      }
    },
    "why": { ... },
    "future": { ... }
  }
}
```

## The Model

The model is [Kev-4B](https://huggingface.co/jaredpalmer/kev-4b){target="_blank"}, an open System One model that you can run yourself. It accepts the same requests as Jev and returns answers in the same format. It has three parts:

- a backbone, [Qwen3.5-4B-Base](https://huggingface.co/Qwen/Qwen3.5-4B-Base){target="_blank"}, with 4.2 billion weights,
- a LoRA adapter trained on top of the backbone,
- a small answer head that scores each option.

This guide does a **full fine-tune** starting from Kev-4B: every weight in the model trains, not only the adapter.

## Steps and Epochs

An **optimizer step** is one update to the model's weights. Each step here trains on 16 filings, so one **epoch**, a pass over every training filing once, is 52,757 ÷ 16 ≈ 3,300 steps, and three epochs are about 9,900 steps.

More epochs let the model learn more from the same data, but past some point it starts to memorize the training filings and does worse on new ones. The training job keeps a checkpoint at the end of each epoch, and scoring each one on the validation filings shows where that point is.

## Why One GPU

`yen-gpu4` has two H200 GPUs with 141 GB of memory each, connected over PCIe with no NVLink. Copying gradients between them over PCIe at every step would be too slow, so this guide trains on one GPU.

To train across several GPUs or several nodes, use [Marlowe](https://docs.marlowe.stanford.edu/){target="_blank"}, which has nodes of eight H100s connected with NVLink. The [Marlowe GPU hackathon](https://gsbdarc.github.io/marlowe-hackathon/){target="_blank"} has Slurm jobs for the same full fine-tune on Marlowe:

- [`03_train_1gpu.slurm`](https://github.com/gsbdarc/marlowe-hackathon/blob/main/slurm/marlowe/03_train_1gpu.slurm){target="_blank"}: one H100
- [`04_train_8gpu.slurm`](https://github.com/gsbdarc/marlowe-hackathon/blob/main/slurm/marlowe/04_train_8gpu.slurm){target="_blank"}: all eight H100s on one node, sharded with FSDP2
- [`05_train_2node.slurm`](https://github.com/gsbdarc/marlowe-hackathon/blob/main/slurm/marlowe/05_train_2node.slurm){target="_blank"}: 16 H100s across two nodes, with resume points

## Why 24 CPUs and 92 GB of Memory

A full fine-tune on one GPU keeps the bf16 weights on the GPU and the fp32 master weights and optimizer state in the node's main memory. A 30-step test peaked at 65 GB of host memory.

The `gpu` partition allows at most 4,000 MB of memory per CPU, so asking for 92 GB means asking for 24 CPUs.

## Where Everything Lives

Everything for this post is in one repository, [gsbdarc/local-finetune](https://github.com/gsbdarc/local-finetune){target="_blank"}. It splits files between two places on the Yens by how long they need to last:

| What | Where | Why there |
|---|---|---|
| Kev's code and Python environment, about 8 GB | your project directory | it takes a while to build and has to last |
| Training, validation and test files | your project directory | your data, backed up |
| Scored answers | your project directory | your results |
| Model weights, about 17 GB | `/scratch/users/$USER` | downloaded again in a few minutes if scratch is cleaned |
| Training runs and checkpoints, tens of GB | `/scratch/users/$USER` | large; copy the checkpoint you keep to your project directory |
| Caches (Hugging Face, Triton, uv, CUDA) | `/scratch/users/$USER` | made again on the next run |

Scratch is not backed up and is cleaned regularly. See [Storage on the Yens](/_user_guide/storage/){target="_blank"} for the limits on each.

Python environments cannot be moved once built: the environment's scripts record the path they were built at. Build it where it will stay, in project space.

## Set the Paths

`env.sh` sets every path and cache location, so nothing large lands in your 80 GB home directory. Start on an interactive Yen node, clone the repository into your project directory, and point `PROJECT` at it:

```bash title="Clone the repository into your project directory"
cd /zfs/projects/students/<your-project-dir>
git clone https://github.com/gsbdarc/local-finetune.git
cd local-finetune
export PROJECT=$PWD
source env.sh
```

This is all of `env.sh`:

```bash title="env.sh"
# Paths and caches for local-finetune on the Yens. Source it, don't run it:  source env.sh
# Set PROJECT to your own project directory before sourcing; the default is DARC's.
# Project space lasts and is backed up: Kev's Python environment, the training data, results.
# Scratch is cleaned regularly: models, caches and training runs, all of which can be downloaded or made again.
export PROJECT=${PROJECT:-/zfs/projects/darc/local-finetune}
export SCRATCH=/scratch/users/$USER/local-finetune

export KEV_HOME=$PROJECT/kev                           # Kev's code and Python environment, built by setup.sh
export PY=$KEV_HOME/kev/.venv/bin/python
export UV_PYTHON_INSTALL_DIR=$KEV_HOME/uv-python      # the environment's python links here: keep it next to the env
export UV_CACHE_DIR=$SCRATCH/.cache/uv UV_LINK_MODE=copy   # cache on scratch; copy, since it is another file system
export HACK=$PROJECT/marlowe-hackathon                 # the hackathon's data and scoring scripts, cloned by setup.sh

export DATA=${DATA:-/zfs/projects/darc/marlowe_hackathon/shared/data/jev}   # Jev's labels (DARC staff only)
export CLASS_DATA=$PROJECT/data                        # train, valid, test1000, built by setup.sh
export RESULTS=$PROJECT/results                        # scored answers

export HF_HOME=$SCRATCH/.cache/huggingface
export HF_HUB_CACHE=$SCRATCH/models                    # model weights, downloaded by setup.sh
export HF_HUB_OFFLINE=1                                # jobs never download; setup.sh turns this off to download
export HF_HUB_DISABLE_UPDATE_CHECK=1
export RUNS=$SCRATCH/runs                              # checkpoints: copy the one you keep to $PROJECT
export XDG_CACHE_HOME=$SCRATCH/.cache PIP_CACHE_DIR=$SCRATCH/.cache/pip
export TRITON_CACHE_DIR=$SCRATCH/.cache/triton TORCHINDUCTOR_CACHE_DIR=$SCRATCH/.cache/inductor
export CUDA_CACHE_PATH=$SCRATCH/.cache/nv MPLCONFIGDIR=$SCRATCH/.cache/matplotlib
export FLASHINFER_WORKSPACE_DIR=$SCRATCH/.cache/flashinfer
export WANDB_MODE=disabled
mkdir -p "$KEV_HOME" "$CLASS_DATA" "$RESULTS" "$HF_HOME" "$HF_HUB_CACHE" "$RUNS" "$XDG_CACHE_HOME"
```

- `UV_PYTHON_INSTALL_DIR` sits next to the environment because the environment's `python` is a link into it. If it were on scratch, cleaning scratch would break the environment.
- `HF_HUB_OFFLINE=1` stops jobs from contacting Hugging Face, so a training run never pauses to download a model. The download step below turns it off for that one command.
- The Triton, TorchInductor and CUDA caches hold compiled GPU kernels. They default to your home directory and can grow to several GB.

Every job in the repository sources `env.sh` first. If you set `PROJECT` in your shell when you submit, Slurm passes it on to the job.

## Setup

`setup.sh` runs steps 1 to 4 below in order, from an interactive Yen node, and skips what is already there. They are listed here so you can see what it does or run them one at a time. Source `env.sh` first in the same terminal.

```bash title="Steps 1 to 4 at once"
bash setup.sh
```

### 1. Get the Data and Scoring Scripts

The script that builds the training files and the scripts that score a model live in the [gsbdarc/marlowe-hackathon](https://github.com/gsbdarc/marlowe-hackathon){target="_blank"} repository. Clone it at the commit this guide was tested with:

```bash title="Clone the data and scoring scripts"
git clone https://github.com/gsbdarc/marlowe-hackathon.git $HACK
git -C $HACK checkout db9a3ba
```

### 2. Build Kev's Python Environment

[uv](https://docs.astral.sh/uv/){target="_blank"} is not installed on the Yens, so install it into `$KEV_HOME` first. Then clone Kev at a tested commit and build its environment, which takes a few minutes and about 8 GB:

```bash title="Install uv"
python3 -m pip install -q --target $KEV_HOME/uv-pkg "uv==0.13.1"
mkdir -p $KEV_HOME/bin && ln -sf $KEV_HOME/uv-pkg/bin/uv $KEV_HOME/bin/uv
```

```bash title="Clone Kev and build its environment"
git clone https://github.com/jaredpalmer/kev.git $KEV_HOME/kev
cd $KEV_HOME/kev && git checkout 53cb0b5
$KEV_HOME/bin/uv sync --extra serve
```

Kev's model, Qwen3.5-4B-Base, uses Gated DeltaNet attention layers. Their GPU kernels need Triton 3.7.1 on Hopper GPUs such as the H200, and the short convolution needs its own CUDA build. Install both on top of the environment:

```bash title="Install the GPU kernels"
$KEV_HOME/bin/uv pip install --python .venv/bin/python -q flash-linear-attention==0.5.2 triton==3.7.1 wandb
$KEV_HOME/bin/uv pip install --python .venv/bin/python -q --no-deps \
  "https://github.com/Dao-AILab/causal-conv1d/releases/download/v1.7.0/causal_conv1d-1.7.0%2Bcu12torch2.8cxx11abiTRUE-cp313-cp313-linux_x86_64.whl"
cd -
```

Check the environment loads and has the right Triton:

```bash title="Check the environment"
$PY -c "import torch, triton, kev; print(torch.__version__, triton.__version__)"
```

```{ .yaml .no-copy title="Expected output" }
2.8.0+cu128 3.7.1
```

### 3. Download the Models

Download Kev-4B and its base model into `$HF_HUB_CACHE` on scratch, about 17 GB. Both are public, so no Hugging Face token is needed:

```bash title="Download the models to scratch"
HF_HUB_OFFLINE=0 $KEV_HOME/kev/.venv/bin/hf download jaredpalmer/kev-4b --revision v1.0
HF_HUB_OFFLINE=0 $KEV_HOME/kev/.venv/bin/hf download Qwen/Qwen3.5-4B-Base --revision main
```

When scratch is cleaned and the models are gone, run this step again, or `bash setup.sh`, which skips everything already in place.

### 4. Build the Data

Turn Jev's labels into Kev's training, validation and test files in `$PROJECT/data`:

```bash title="Build train.jsonl, valid.jsonl and test1000.jsonl"
cd $HACK/scripts && $PY make_kev_data.py --out $CLASS_DATA && cd -
```

```{ .yaml .no-copy title="Expected output (last lines)" }
/zfs/projects/darc/local-finetune/data/train.jsonl: 54,426 records, 27,213 CEO changes
/zfs/projects/darc/local-finetune/data/valid.jsonl: 2,000 records, 1,019 CEO changes
/zfs/projects/darc/local-finetune/data/test1000.jsonl: 1,000 records, 700 CEO changes
```

Jev's labels are in DARC's project space, so this step works only for DARC staff. With your own data, skip it and put your files in `$PROJECT/data` (see [Running It on Your Own Data](#running-it-on-your-own-data)).

### 5. Merge Kev-4B into Full Weights

Kev-4B is released as a LoRA adapter. A full fine-tune starts from full weights, so fold the adapter into its base model once. This runs as a batch job and writes about 8 GB to scratch:

```bash title="Merge Kev-4B's adapter into full weights"
sbatch slurm/00_merge.slurm
```

## The Training Job

`slurm/01_train.slurm` trains for three epochs by default. Set `STEPS` to stop after a fixed number of steps instead, for a short test run before committing a GPU for a day:

```bash title="Three epochs, or a 100-step test run"
sbatch slurm/01_train.slurm
STEPS=100 sbatch slurm/01_train.slurm
```

```bash title="slurm/01_train.slurm"
#!/bin/bash -l
#SBATCH -J train
#SBATCH -p gpu
#SBATCH -G 1
#SBATCH -C GPU_MODEL:H200
#SBATCH -c 24
#SBATCH --mem=92G
#SBATCH -t 1-00:00:00
#SBATCH -o logs/%x-%j.out

set -euo pipefail
source env.sh
EPOCHS=${EPOCHS:-3}
STEPS=${STEPS:-0}                                # 0: no step limit, train every epoch
if [ "$STEPS" -gt 0 ]; then RUN=${RUN:-steps$STEPS}; else RUN=${RUN:-epochs$EPOCHS}; fi
# With no step limit, keep a checkpoint at the end of every epoch but the last (1/3,2/3 for 3 epochs)
if [ "$STEPS" -gt 0 ]; then FRACTIONS=none
else FRACTIONS=$(python3 -c "print(','.join(f'{i / $EPOCHS:.6f}' for i in range(1, $EPOCHS)) or 'none')"); fi
mkdir -p logs
echo "job start: $(date '+%F %T') on $(hostname): $(nvidia-smi --query-gpu=name --format=csv,noheader | paste -sd,)"
nvidia-smi --query-gpu=timestamp,index,name,utilization.gpu,memory.used,memory.total --format=csv -l 15 \
  > "logs/gpu-$SLURM_JOB_ID.csv" &
cd "$KEV_HOME/kev"
$PY -m kev.train --data "$CLASS_DATA/train.jsonl" --base Qwen/Qwen3.5-4B-Base \
  --init_from "$SCRATCH/kev-4b-full/checkpoint" --full_ft 1 --weights_dtype bf16 --dtype bf16 --checkpointing 1 \
  --device cuda --lr 2e-5 --batch 1 --accum 16 --max_state 2048 --seed 0 \
  --epochs "$EPOCHS" --max_steps "$STEPS" --out "$RUNS/$RUN" \
  --resume 1 --save_every_minutes 60 --snapshot_fractions "$FRACTIONS"
echo "job end: $(date '+%F %T') after $((SECONDS / 60)) min"
```

- `-C GPU_MODEL:H200` sends the job to `yen-gpu4`, the only Yen node with H200s. See [Using GPUs on the Yens](/_user_guide/using_gpu/){target="_blank"} for the other GPU types and the [Slurm partition limits](/_user_guide/slurm/){target="_blank"} for the `gpu` partition.
- `--batch 1 --accum 16` is 16 filings per optimizer step, one at a time, with the gradients added up before each update.
- `--epochs 3` with `--max_steps 0` lets the learning rate schedule span all three epochs.
- `--snapshot_fractions` keeps a loadable checkpoint at the end of each epoch, so each one can be scored.

## The Time Limit

Jobs on the `gpu` partition stop after one day. The training job writes a resume point to `$RUNS/epochs3/resume` every hour. If it hits the limit before the third epoch ends, submit the same command again and it continues from the last resume point:

```bash title="Continue a run that hit the time limit"
sbatch slurm/01_train.slurm
```

Keep the settings the same when you resubmit. A resume point continues only a run with the same training arguments.

## Watching the Job

```bash title="Check the job and follow its log"
squeue -u $USER
tail -f logs/train-<jobid>.out
```

The job records GPU memory and utilization every 15 seconds in `logs/gpu-<jobid>.csv`. To see the seconds per step and the projected hours per epoch, run `step_times.py` on the run folder:

```bash title="Seconds per step and hours per epoch"
source env.sh
$PY $HACK/scripts/step_times.py $RUNS/epochs3
```

## Results

<!-- TODO: fill in from the fresh runs once they finish. -->

The first row is the starting point: Kev-4B as released, before any of the training in this post. Kev-4B is already a LoRA fine-tune of Qwen3.5-4B-Base, and the full fine-tune here continues from it, so the rows below show what three more epochs add. Scores are agreement with Jev on the status question for the 1,000 test filings. **Status, all filings** is weighted back to the whole 2022 to 2026 split. **Status, CEO changes** counts only the filings where Jev says the CEO changed, which are harder to label.

| Run | Steps | Training time on one H200 | Status, all filings | Status, CEO changes | CEO change F1 |
|---|---|---|---|---|---|
| Starting point: Kev-4B as released | 0 | none | 0.883 | 0.584 | 0.839 |
| Epoch 1 | | | | | |
| Epoch 2 | | | | | |
| Epoch 3 | | | | | |

`slurm/02_score.slurm` serves a model on one GPU, answers the filings with it, and scores the answers against Jev's. The end-of-epoch snapshots are in `$RUNS/epochs3-snapshots`:

```bash title="Score Kev-4B as released, the final checkpoint, and each epoch"
sbatch slurm/02_score.slurm jaredpalmer/kev-4b@v1.0 released
sbatch slurm/02_score.slurm $RUNS/epochs3 epochs3
ls $RUNS/epochs3-snapshots
sbatch slurm/02_score.slurm $RUNS/epochs3-snapshots/step-<N> epoch1
```

Add `valid` as a third argument to score on the 2,000 validation filings instead.

!!! important "Choose on validation, report on test"
    Pick the number of epochs by the scores on the 2,000 validation filings, then report that one checkpoint's score on the test filings. Choosing the epoch by its test score overstates how well the model will do on new filings.

## Running It on Your Own Data

Jev's labels are in DARC's project space, so step 4 of setup builds the training files only for DARC staff. To fine-tune on your own task, put your own `train.jsonl`, `valid.jsonl` and `test1000.jsonl` in `$PROJECT/data`, one filing or document per line in the [record format above](#the-data). Each question needs its options in `criteria`, your answer in `label`, and a probability for each option in `target`. A hand label puts 1.0 on one option and 0.0 on the rest, as in the status question above.

!!! warning "Check your data license"
    Training locally keeps the data on Stanford systems, but many data licenses restrict machine learning use on their own terms. Review your data agreement before training a model on licensed data, and contact the [DAG team at the Research Hub](https://gsbresearchhub.stanford.edu/support-units/data-acquisition-and-governance){target="_blank"} with licensing questions.
