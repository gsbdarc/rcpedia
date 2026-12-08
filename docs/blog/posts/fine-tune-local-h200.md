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

At the [Marlowe GPU hackathon](https://gsbdarc.github.io/marlowe-hackathon/){target="_blank"} on November 13, participants fine-tuned a small open model to read SEC 8-K filings and answer three questions about CEO turnover. Every training job in the room ran for 100 optimizer steps, about 3% of one pass over the training data. That was enough to measure seconds per step and GPU-hours on 1, 8 and 16 GPUs, but not enough to train the model as far as it can go.

This post takes the hackathon's one-GPU job and runs it for three full epochs on a single H200 on the Yens. The model, the data and the training all stay on Stanford systems.

<!-- more -->

If you are new to fine-tuning, start with our earlier post, [Fine-Tuning Open Source Models](/blog/2025/11/07/fine-tuning-open-source-models/){target="_blank"}. It covers LoRA, data formats and when fine-tuning is worth it, using a cloud service for the training step. Here the training runs locally.

## The task

Each record is one 8-K filing with an Item 5.02 section (departure or appointment of officers and directors). The model answers three questions about it, such as whether the CEO left. The labels come from **Jev**, a large hosted model, and the model being trained is **Kev-4B**: [Qwen3.5-4B-Base](https://huggingface.co/Qwen/Qwen3.5-4B-Base){target="_blank"} with a small answer head on top. The hackathon's [task page](https://gsbdarc.github.io/marlowe-hackathon/task/){target="_blank"} describes the questions and the data in detail.

The training file has 54,426 filings. Kev drops the 1,669 longest, so each epoch trains on 52,757.

## Steps and epochs

An **optimizer step** is one update to the model's weights. Each step here trains on 16 filings, so one **epoch**, a pass over every filing once, is 52,757 ÷ 16 ≈ 3,300 steps.

| Run | Steps | Share of the data seen |
|---|---|---|
| Hackathon job | 100 | about 3% of one epoch |
| This post | about 9,900 | three epochs |

The hackathon fixed the step count so that every run's time per step compared. For a model you intend to use, you train on all of the data, usually more than once, and then check on held-out filings whether the extra epochs helped.

## Why one GPU

`yen-gpu4` has two H200 GPUs with 141 GB of memory each, connected over PCIe with no NVLink. A full fine-tune split across two GPUs spends most of each step copying weights and gradients between them over PCIe, so the second GPU does not make the job faster. Use one.

If you need several GPUs on one job, [Marlowe](https://docs.marlowe.stanford.edu/){target="_blank"} has nodes of eight H100s connected with NVLink. The hackathon's [Advanced track](https://gsbdarc.github.io/marlowe-hackathon/advanced/){target="_blank"} measures how that scales.

## Why 24 CPUs and 92 GB of memory

This is a **full fine-tune**: every one of the model's 4 billion weights trains, unlike a LoRA adapter, which trains well under 1% of them. On one GPU, Kev keeps the bf16 weights on the GPU and the fp32 master weights and optimizer state in the node's main memory. A 30-step test peaked at 65 GB of host memory.

The `gpu` partition allows at most 4,000 MB of memory per CPU, so asking for 92 GB means asking for 24 CPUs.

## Where everything lives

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

## Set the paths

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

### 1. Get the hackathon scripts

The data builder and the scoring scripts come from the hackathon repository, at the commit this post was tested with:

```bash title="Clone the hackathon repository"
git clone https://github.com/gsbdarc/marlowe-hackathon.git $HACK
git -C $HACK checkout db9a3ba
```

### 2. Build Kev's Python environment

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

### 3. Download the models

Download Kev-4B and its base model into `$HF_HUB_CACHE` on scratch, about 17 GB. Both are public, so no Hugging Face token is needed:

```bash title="Download the models to scratch"
HF_HUB_OFFLINE=0 $KEV_HOME/kev/.venv/bin/hf download jaredpalmer/kev-4b --revision v1.0
HF_HUB_OFFLINE=0 $KEV_HOME/kev/.venv/bin/hf download Qwen/Qwen3.5-4B-Base --revision main
```

When scratch is cleaned and the models are gone, run this step again, or `bash setup.sh`, which skips everything already in place.

### 4. Build the data

Turn Jev's labels into Kev's training, validation and test files in `$PROJECT/data`:

```bash title="Build train.jsonl, valid.jsonl and test1000.jsonl"
cd $HACK/scripts && $PY make_kev_data.py --out $CLASS_DATA && cd -
```

```{ .yaml .no-copy title="Expected output (last lines)" }
/zfs/projects/darc/local-finetune/data/train.jsonl: 54,426 records, 27,213 CEO changes
/zfs/projects/darc/local-finetune/data/valid.jsonl: 2,000 records, 1,019 CEO changes
/zfs/projects/darc/local-finetune/data/test1000.jsonl: 1,000 records, 700 CEO changes
```

Jev's labels are in DARC's project space, so this step works only for DARC staff. With your own data, skip it and put your files in `$PROJECT/data` (see [Running it on your own data](#running-it-on-your-own-data)).

### 5. Merge Kev-4B into full weights

Kev-4B is released as a LoRA adapter. A full fine-tune starts from full weights, so fold the adapter into its base model once. This runs as a batch job and writes about 8 GB to scratch:

```bash title="Merge Kev-4B's adapter into full weights"
sbatch slurm/00_merge.slurm
```

## The training job

`slurm/01_train.slurm` trains for three epochs by default. Set `STEPS` to stop after a fixed number of steps instead, which is how the hackathon ran it:

```bash title="Three epochs, or the hackathon's 100 steps"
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

## The time limit

Jobs on the `gpu` partition stop after one day. The training job writes a resume point to `$RUNS/epochs3/resume` every hour. If it hits the limit before the third epoch ends, submit the same command again and it continues from the last resume point:

```bash title="Continue a run that hit the time limit"
sbatch slurm/01_train.slurm
```

Keep the settings the same when you resubmit. A resume point continues only a run with the same training arguments.

## Watching the job

```bash title="Check the job and follow its log"
squeue -u $USER
tail -f logs/train-<jobid>.out
```

The job records GPU memory and utilization every 15 seconds in `logs/gpu-<jobid>.csv`. To see the seconds per step and the projected hours per epoch, run the hackathon's `step_times.py` on the run folder:

```bash title="Seconds per step and hours per epoch"
source env.sh
$PY $HACK/scripts/step_times.py $RUNS/epochs3
```

## Results

<!-- TODO: fill in from the fresh runs once they finish. -->

The first row is the starting point: Kev-4B as released, before any of the training in this post. Kev-4B is already a LoRA fine-tune of Qwen3.5-4B-Base, and the full fine-tune here continues from it, so the rows below show what three more epochs add. Scores are agreement with Jev on the 1,000 test filings: **status, all filings** is weighted back to the whole test split, and **status, CEO changes** counts only the filings where Jev says the CEO changed, the harder case.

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

## Running it on your own data

The hackathon's labeled filings are in DARC's project space, so step 4 of `setup.sh` builds them only for DARC staff. To fine-tune on your own task, put your own `train.jsonl`, `valid.jsonl` and `test1000.jsonl` in `$PROJECT/data` in Kev's record format, described on the hackathon's [task page](https://gsbdarc.github.io/marlowe-hackathon/task/){target="_blank"}.

!!! warning "Check your data license"
    Training locally keeps the data on Stanford systems, but many data licenses restrict machine learning use on their own terms. Review your data agreement before training a model on licensed data, and contact the [DAG team at the Research Hub](https://gsbresearchhub.stanford.edu/support-units/data-acquisition-and-governance){target="_blank"} with licensing questions.
