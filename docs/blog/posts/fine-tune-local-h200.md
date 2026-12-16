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

This guide fine-tunes Kev-4B, a 4-billion-parameter open model, on one H200 GPU on the Yens. The example task is reading SEC 8-K filings about executive changes and deciding what happened to the company's CEO: whether the CEO left, why, and whether the change was announced in advance. The model trains for three full passes over more than 54,000 filings labeled by a much larger hosted model.

Everything runs on Stanford systems, and no filing is sent to an outside service, so the same setup works for data whose license or data use agreement keeps it at Stanford.

<!-- more -->

!!! warning "Check your data license"
    Many data licenses restrict machine learning use on their own terms. Review your data agreement before training a model on [licensed data](/_policies/security/#licensed-data){target="_blank"}, and contact the [DAG team at the Research Hub](https://gsbresearchhub.stanford.edu/support-units/data-acquisition-and-governance){target="_blank"} with licensing questions.

If you are new to fine-tuning, start with our earlier post, [Fine-Tuning Open Source Models](/blog/2025/11/07/fine-tuning-open-source-models/){target="_blank"}. It covers LoRA, data formats and when fine-tuning is worth it, using a cloud service for the training step. This guide runs the training on the Yens instead.

## The Task

When a public company's CEO changes, the company reports it in a Form 8-K under **Item 5.02**, the item for departures and appointments of directors and officers. Most Item 5.02 filings are about someone else, such as a new director, a CFO who retires, or a change in pay, and the ones about the CEO rarely say why the CEO left.

For example, a [Xponential Fitness 8-K filed in May 2025](https://www.sec.gov/Archives/edgar/data/1802156/000119312525120372/d830201d8k.htm){target="_blank"} reports that the CEO plans to retire for health reasons and will stay on until a successor is found.

The model reads the Item 5.02 text of a filing like this one and answers three questions with fixed answers:

- **Q1. Status.** What happens to the CEO? There are eight options: not a CEO change, temporary leave, becomes executive chair, becomes non-executive chair, stays as a director only, takes another role at the company, leaves the company entirely, or an interim CEO steps aside.
- **Q2. Why.** If the CEO is leaving, why, judging only from the filing? There are eight options: died, illness, pushed out over performance, dismissed over legal or policy violations, retired, new job, other, or no reason given.
- **Q3. Future.** Was the change announced in advance? The answer is yes or no.

For the Xponential filing, the answers are:

- **Q1. Status.** *Leaves the company entirely*, since the CEO is giving up both the CEO role and the board seat.
- **Q2. Why.** *Illness*, since the filing says the CEO is retiring due to health reasons.
- **Q3. Future.** *Yes*, since the CEO stays on until a successor is found.

## System One Models

Both models in this guide are **System One** models, a type of model defined by TypeSafe, the company that makes [**Jev**](https://docs.typesafe.ai/concepts/system-one){target="_blank"}. A System One model answers questions about a document by giving a probability for every possible answer, instead of writing a reply. You send it the document, called the **state**, and a set of questions with fixed answers.

Each question has a type:

- **Choice** asks the model to pick one of a set of named options. Q1 (status) and Q2 (why) are Choice questions.
- **Noul** is a yes-or-no question, and the model gives the probability of yes. Q3 (future) is a Noul question.
- **Score** places the document on ordered levels, such as low, medium and high. This guide does not use it.

A probability near 100% means the model is sure. Lower ones point to the filings worth checking by hand.

## The Data

The labels come from Jev, which answered the three questions for every Item 5.02 filing from 2004 to 2026. This is [knowledge distillation](https://arxiv.org/abs/2402.13116){target="_blank"}: a large model teaches a smaller one a specific task, with Jev as the teacher and the local model as the student. The student trains on Jev's probability for every option, not only its top answer, so it also learns which filings are close calls, a variant called soft-label distillation.

For the Xponential filing, the state is its Item 5.02 text:

!!! quote state "The state"
    Xponential Fitness, Inc.  
    Form 8-K filed 2025-05-15, Item 5.02

    On May 15, 2025, Xponential Fitness, Inc. (the “Company”) announced that Mark King, the Company’s Chief Executive Officer (“CEO”) and a member of the Company’s board of directors (the “Board”), has informed the Company’s Board that he intends to retire as the Company’s CEO and as a Director due to health reasons. Mr. King will continue to serve as the Company’s CEO throughout the search process for a successor until his retirement.

Jev labeled it with these probabilities:

- **Q1. Status.** 94% that the CEO leaves the company entirely, 3% that the CEO stays in another role, and the rest spread over the other options.
- **Q2. Why.** 82% illness and 18% voluntary retirement. The filing says both: the CEO intends to retire, due to health reasons.
- **Q3. Future.** 76% that the change was announced in advance.

The filings are split by year, so every test filing is later than anything the model trained on:

| File | Filings | Filing years | Used for |
|---|---|---|---|
| `train.jsonl` | 54,426 | 2004 to 2018 | training |
| `valid.jsonl` | 2,000 | 2019 to 2021 | choosing settings, such as how many epochs |
| `test1000.jsonl` | 1,000 | 2022 to 2026 | reporting the final score |

For Q1 (status), a CEO change is a rare class: most Item 5.02 filings are not about a CEO change. So we balanced the classes in the training data: in half of the training filings Jev's answer to Q1 is a CEO change, and in the other half it is *not a CEO change*.

This is the Xponential filing's record. `state` is the text the model reads, and each question lists its options in `criteria` and Jev's probability for each option in `target`:

```{ .json .no-copy .scroll-record title="The Xponential record" }
{
  "state": "Xponential Fitness, Inc.\nForm 8-K filed 2025-05-15, Item 5.02\n\nOn May 15, 2025, Xponential Fitness, Inc. (the “Company”) announced that Mark King, the Company’s Chief Executive Officer (“CEO”) and a member of the Company’s board of directors (the “Board”), has informed the Company’s Board that he intends to retire as the Company’s CEO and as a Director due to health reasons. Mr. King will continue to serve as the Company’s CEO throughout the search process for a successor until his retirement.",
  "questions": {
    "status": {
      "type": "choice",
      "instructions": "What happens to the company's chief executive officer, according to this filing?",
      "criteria": {
        "the CEO is not leaving the CEO position (the filing is about someone else)": null,
        "the CEO is stepping away temporarily (medical or other leave) and is expected to return": null,
        "the CEO gives up the CEO title and becomes executive chair": null,
        "the CEO gives up the CEO title and becomes non-executive (independent) chair": null,
        "the CEO gives up the CEO title and stays only as a board member (not chair)": null,
        "the CEO gives up the CEO title but stays at the company in another executive or advisory role": null,
        "the CEO is leaving the company entirely (including death)": null,
        "an interim or acting CEO is stepping aside for a permanent one": null
      },
      "target": {
        "the CEO is not leaving the CEO position (the filing is about someone else)": 0.01,
        "the CEO is stepping away temporarily (medical or other leave) and is expected to return": 0.01,
        "the CEO gives up the CEO title and becomes executive chair": 0.0,
        "the CEO gives up the CEO title and becomes non-executive (independent) chair": 0.0,
        "the CEO gives up the CEO title and stays only as a board member (not chair)": 0.01,
        "the CEO gives up the CEO title but stays at the company in another executive or advisory role": 0.03,
        "the CEO is leaving the company entirely (including death)": 0.94,
        "an interim or acting CEO is stepping aside for a permanent one": 0.0
      }
    },
    "why": {
      "type": "choice",
      "instructions": "If the chief executive is leaving the CEO position, why, according to this filing? Judge only from what the filing says.",
      "criteria": {
        "the departing CEO died in office": null,
        "the departing CEO left because of illness": null,
        "the departing CEO was pushed out over job performance": null,
        "the departing CEO was dismissed over legal or policy violations": null,
        "the departing CEO retired voluntarily": null,
        "the departing CEO left for a new job or venture": null,
        "other: interim CEO stepping aside, merger or acquisition, company closed, or not a real turnover": null,
        "the filing gives no reason for the departure": null
      },
      "target": {
        "the departing CEO died in office": 0.0,
        "the departing CEO left because of illness": 0.82,
        "the departing CEO was pushed out over job performance": 0.0,
        "the departing CEO was dismissed over legal or policy violations": 0.0,
        "the departing CEO retired voluntarily": 0.18,
        "the departing CEO left for a new job or venture": 0.0,
        "other: interim CEO stepping aside, merger or acquisition, company closed, or not a real turnover": 0.0,
        "the filing gives no reason for the departure": 0.0
      }
    },
    "future": {
      "type": "noul",
      "instructions": "Does the change to the CEO position take effect at a future date (announced in advance), rather than immediately or already?",
      "target": {
        "false": 0.24,
        "true": 0.76
      }
    }
  }
}
```

- **`criteria`:** each option is a key, and its value is an optional description that tells the model more about that option. Every value here is `null`, meaning no description, because each option is already a full sentence.
- **`target`:** Jev's probability for every option, the numbers listed above. Kev's trainer trains against `target`, so the model learns from the whole distribution.
- **`label`:** a single answer per question, such as Jev's top option. Training on labels alone is hard-label distillation: the student learns what the teacher picked but not how sure it was. This guide trains on `target` instead, so the record above leaves `label` out.
- **`future`:** a Noul question, so its options are true and false.

## The Model

The model is [Kev-4B](https://huggingface.co/jaredpalmer/kev-4b){target="_blank"}, an open System One model that you can run yourself. Code written to send requests to Jev can send them to Kev unchanged. It has three parts:

- a backbone, [Qwen3.5-4B-Base](https://huggingface.co/Qwen/Qwen3.5-4B-Base){target="_blank"}, with 4.2 billion weights,
- a LoRA adapter trained on top of the backbone,
- a small answer head that scores each option.

This guide does a **full fine-tune** starting from Kev-4B: every weight in the model trains, not only the adapter.

## How Training Works

Training changes the model a little at a time, in thousands of small updates called **optimizer steps**. In each step, the model answers a few filings, the trainer measures how far its probabilities are from Jev's `target`, and the optimizer adjusts every weight to bring them closer. The trainer is Kev's own, `kev.train`: a PyTorch training loop built on Hugging Face Transformers, with the AdamW optimizer.

These are the choices we made for the training job. They are not tuned or optimal, only reasonable starting points. To try other settings, train with them and compare the scores on the validation filings. Trying many settings this way and keeping the best is called hyperparameter optimization; here each try is a full training run of about 17 hours. Our choices:

- **16 filings per step.** Each update adds up the gradients from 16 filings (`--accum 16`), which points the weights in a steadier direction than a single filing would. The model reads those 16 one at a time (`--batch 1`), so there is no padding. The filings range from a median of 385 tokens to about 11,000, and reading several at once would mean padding each short filing to the length of the longest one, which wastes GPU memory.
- **A learning rate of `2e-5`.** The learning rate sets how big each update to the weights is. Kev's default, `2e-4`, is ten times larger, a size that is common when only a small adapter trains. In a full fine-tune every weight in the model changes, and updates that large could erase what the model already learned, so we use a smaller rate. The rate also changes during training: it starts low, climbs to `2e-5` over the first 10% of steps, then falls back toward zero by the end.
- **Three epochs.** An **epoch** is one pass over all 54,426 training filings, which at 16 filings per step is about 3,400 steps. More epochs let the model learn more from the same data, but past some point it starts to memorize the training filings and does worse on new ones. The job keeps a checkpoint at the end of each epoch, so you can score each one on the validation filings and see where that point is.

One H200 trains about 2.7 filings a second, so a step takes about 6 seconds, an epoch about 5.5 hours, and the three epochs about 17 hours.

## Memory and CPUs

The training job asks Slurm for one H200, 24 CPUs and 92 GB of memory. A full fine-tune on one GPU keeps the bf16 weights on the GPU and the fp32 master weights and optimizer state in the node's main memory. The three-epoch run peaked at 70 GB of host memory and 22 GB of GPU memory.

The `gpu` partition allows at most 4,000 MB of memory per CPU, so 92 GB of memory takes 24 CPUs. The job asks for 92 GB to leave room above the 70 GB peak.

## Where Everything Lives

You can keep files in your home directory, in a project space or on scratch:

- **Home** (`/home/users/$USER`) has a limit of 80 GB. Kev's environment, the models and the training runs together are well over that, so nothing large goes there. Many tools also put their caches in home by default, which is why `env.sh` moves them.
- **[Project space](/_user_guide/storage/#project-directory){target="_blank"}** (`/yen/projects/...`) is 1 TB for a faculty project and 200 GB for a student project. It is backed up and can be shared with collaborators, so it holds what is slow to rebuild or cannot be replaced: the environment, the data and the results.
- **[Scratch](/_user_guide/storage/#per-user-scratch){target="_blank"}** (`/scratch/users/$USER`) has much more room but is not backed up, and files older than 90 days are deleted at each scheduled downtime. It holds what can be downloaded or made again: the models, the caches and the training runs.

See [Storage on the Yens](/_user_guide/storage/){target="_blank"} for the details. The repository, [gsbdarc/local-finetune](https://github.com/gsbdarc/local-finetune){target="_blank"}, keeps nothing in home and puts each file in project space or on scratch:

| What | Where | Why there |
|---|---|---|
| Kev's code and Python environment, about 8 GB | your project directory | slow to rebuild |
| Training, validation and test files | your project directory | cannot be replaced |
| Scored answers | your project directory | cannot be replaced |
| Model weights, about 17 GB | `/scratch/users/$USER` | downloaded again in minutes |
| Training runs and checkpoints, tens of GB | `/scratch/users/$USER` | large; copy the checkpoint you keep to your project directory |
| Caches (Hugging Face, Triton, uv, CUDA) | `/scratch/users/$USER` | made again on the next run |

[Python environments](/_user_guide/python_envs/){target="_blank"} cannot be moved once built: the environment's scripts record the path they were built at. Build it where it will stay, in project space.

## Set the Paths

`env.sh` sets every path and cache location, so nothing large lands in your 80 GB home directory. Start on an interactive Yen node, clone the repository into your [project directory](/_user_guide/storage/#project-directory){target="_blank"}, and point `PROJECT` at it:

```bash title="Clone the repository into your project directory"
cd /yen/projects/students/<your-project-dir>
git clone https://github.com/gsbdarc/local-finetune.git
cd local-finetune
export PROJECT=$PWD
source env.sh
```

[`env.sh`](https://github.com/gsbdarc/local-finetune/blob/main/env.sh){target="_blank"} puts Kev's environment, the data and the results under `$PROJECT`, and the models, training runs and caches under `/scratch/users/$USER/local-finetune`. Notes on some of its settings:

- `UV_PYTHON_INSTALL_DIR` sits next to the environment because the environment's `python` is a link into it. If it were on scratch, cleaning scratch would break the environment.
- `HF_HUB_OFFLINE=1` stops jobs from contacting Hugging Face, so a training run never pauses to download a model. The download step below turns it off for that one command.
- The Triton, TorchInductor and CUDA caches hold compiled GPU kernels. They default to your home directory and can grow to several GB.

Every job in the repository sources `env.sh` first.

## Setup

`setup.sh` runs steps 1 to 3 below in order and skips what is already there. They are listed here so you can see what it does. Source `env.sh` first in the same terminal.

```bash title="Steps 1 to 3 at once"
bash setup.sh
```

### 1. Build Kev's Python Environment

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

Kev's model, Qwen3.5-4B-Base, needs Triton 3.7.1 for its GPU kernels on Hopper GPUs such as the H200:

```bash title="Install the GPU kernels"
$KEV_HOME/bin/uv pip install --python .venv/bin/python -q flash-linear-attention==0.5.2 triton==3.7.1 wandb
cd -
```

Check the environment loads and has the right Triton:

```bash title="Check the environment"
$PY -c "import torch, triton, kev; print(torch.__version__, triton.__version__)"
```

```{ .yaml .no-copy title="Expected output" }
2.8.0+cu128 3.7.1
```

### 2. Download the Models

Download Kev-4B and its base model into `$HF_HUB_CACHE` on scratch, about 17 GB. Both are public, so no Hugging Face token is needed:

```bash title="Download the models to scratch"
HF_HUB_OFFLINE=0 $KEV_HOME/kev/.venv/bin/hf download jaredpalmer/kev-4b --revision v1.0
HF_HUB_OFFLINE=0 $KEV_HOME/kev/.venv/bin/hf download Qwen/Qwen3.5-4B-Base --revision main
```

When scratch is cleaned and the models are gone, run this step again, or `bash setup.sh`, which skips everything already in place.

### 3. Add the Data

We prepared the labeled data for this guide. To train on your own task, put `train.jsonl`, `valid.jsonl` and `test1000.jsonl` in `$PROJECT/data` (see [Running It on Your Own Data](#running-it-on-your-own-data)). `setup.sh` reports any that are missing.

### 4. Merge Kev-4B into Full Weights

Kev-4B is released as a LoRA adapter. A full fine-tune starts from full weights, so fold the adapter into its base model once. This runs as a batch job and writes about 8 GB to scratch:

```bash title="Merge Kev-4B's adapter into full weights"
sbatch slurm/00_merge.slurm
```

## The Training Job

`slurm/01_train.slurm` trains for three epochs:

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
mkdir -p logs
if [ "${WANDB:-0}" = 1 ]; then
  WANDB_MODE=online $PY scripts/wandb_watch.py --log logs/train-$SLURM_JOB_ID.out --name epochs3 &
fi

cd $KEV_HOME/kev
$PY -m kev.train \
  --data $CLASS_DATA/train.jsonl \
  --base Qwen/Qwen3.5-4B-Base \
  --init_from $SCRATCH/kev-4b-full/checkpoint \
  --full_ft 1 --weights_dtype bf16 --dtype bf16 --checkpointing 1 --device cuda \
  --lr 2e-5 --batch 1 --accum 16 --max_state 11008 \
  --epochs 3 \
  --out $RUNS/epochs3 \
  --resume 1 --save_every_steps 3402 \
  --snapshot_fractions 0.333333,0.666667
```

```bash title="Submit the training job"
sbatch slurm/01_train.slurm
```

- `-C GPU_MODEL:H200` sends the job to `yen-gpu4`, the only Yen node with H200s. The job uses one of its two GPUs: they are not connected by NVLink, and copying gradients between them over PCIe at every step would be too slow. One H200 has 141 GB of GPU memory, which is enough for this model. See [Using GPUs on the Yens](/_user_guide/using_gpu/){target="_blank"} for the other GPU types and the [Slurm partition limits](/_user_guide/slurm/){target="_blank"} for the `gpu` partition.
- `--max_state 11008` is the longest filing, in tokens, that the trainer keeps. Kev's default is 384 tokens, which would drop about half the filings. The longest training filing is 10,815 tokens, so 11,008 keeps all of them.
- `--save_every_steps 3402` writes a resume point at the end of each epoch (3,402 steps).
- `--snapshot_fractions` keeps a loadable checkpoint after the first and second epochs, so each one can be scored. The final checkpoint is always written.

## The Time Limit

Jobs on the `gpu` partition stop after one day. Three epochs of this data fit in that, but more data or more epochs may not. The training job writes a resume point to `$RUNS/epochs3/resume` at the end of each epoch. If a run hits the limit, submit the same command again and it continues from the last resume point. Training done since that point is lost.

```bash title="Continue a run that hit the time limit"
sbatch slurm/01_train.slurm
```

Keep the settings the same when you resubmit. A resume point continues only a run with the same training arguments.

## Watching the Job

```bash title="Check the job and follow its log"
squeue -u $USER
tail -f logs/train-<jobid>.out
```

To see the seconds per step and the projected hours per epoch, run `step_times.py` on the run folder:

```bash title="Seconds per step and hours per epoch"
source env.sh
$PY scripts/step_times.py $RUNS/epochs3
```

To follow the loss and GPU use as charts, submit with `WANDB=1 sbatch slurm/01_train.slurm`. The job then also starts `scripts/wandb_watch.py`, which reads the loss from the training log and sends it to [Weights & Biases](https://wandb.ai){target="_blank"} (W&B), a website that records each training run and puts runs side by side. Because the script runs on the GPU node, W&B also records the GPUs' use and memory. It needs a free W&B account, with its key set once through `$KEV_HOME/kev/.venv/bin/wandb login`. Never commit the key to a repository.

## Results

The first row is the starting point: Kev-4B as released, before any of the training in this guide. The score is agreement with Jev on the status question, for the test filings where Jev says the CEO changed. These are the hard cases: most filings are not a CEO change, and a model can get those right without learning much.

| Run | Steps | Training time on one H200 | Status agreement on CEO changes |
|---|---|---|---|
| Starting point: Kev-4B as released | 0 | none | 0.589 |
| Epoch 1 | 3,402 | about 5.5 hours | 0.841 |
| Epoch 2 | 6,805 | about 11 hours | 0.850 |
| Epoch 3 | 10,206 | about 16.8 hours | 0.871 |

Most of the gain comes in the first epoch. To choose a checkpoint, score the candidates on the 2,000 validation filings: there epoch 3 also beats epoch 2 (0.889 against 0.866), so epoch 3 is the checkpoint to keep, and 0.871 is its score to report.

On the [Xponential filing](#the-task) from the start of this guide, the answers before and after training look like this. Each cell is the answer the model rates most likely, with its probability:

| Question | Jev | Kev-4B before training | Kev-4B after training |
|---|---|---|---|
| What happens to the CEO? | Leaves the company (94%) | Not a CEO change (30%) | Leaves the company (63%) |
| Why? | Illness (82%) | Illness (59%) | Illness (85%) |
| Announced in advance? | Yes (76%) | Yes (66%) | Yes (79%) |

Before training, Kev's most likely status answer is wrong, and it gives that answer only 30%, with the rest spread over the other options. After training, Kev gives the same answers as Jev on all three questions.

`slurm/02_score.slurm` serves a model on one GPU, answers the filings with it, and scores the answers against Jev's. The end-of-epoch snapshots are in `$RUNS/epochs3-snapshots`:

```bash title="Score Kev-4B as released, the final checkpoint, and each epoch"
sbatch slurm/02_score.slurm jaredpalmer/kev-4b@v1.0 released
sbatch slurm/02_score.slurm $RUNS/epochs3 epochs3
ls $RUNS/epochs3-snapshots
sbatch slurm/02_score.slurm $RUNS/epochs3-snapshots/step-<N>/checkpoint epoch1
```

Add `valid` as a third argument to score on the 2,000 validation filings instead.

!!! important "Choose on validation, report on test"
    Pick the number of epochs by the scores on the 2,000 validation filings, then report that one checkpoint's score on the test filings. Choosing the epoch by its test score overstates how well the model will do on new filings.

## Running It on Your Own Data

To fine-tune on your own task, put your own `train.jsonl`, `valid.jsonl` and `test1000.jsonl` in `$PROJECT/data`, one filing or document per line in the [record format above](#the-data). Each question needs its options in `criteria`, your answer in `label`, and a probability for each option in `target`. A hand label puts 1.0 on one option and 0.0 on the rest.

## More GPUs on Marlowe

To train across several GPUs or several nodes, use [Marlowe](https://docs.marlowe.stanford.edu/){target="_blank"}, which has nodes of eight H100s connected with NVLink. The [Marlowe GPU hackathon](https://gsbdarc.github.io/marlowe-hackathon/){target="_blank"} has Slurm jobs for the same full fine-tune on Marlowe:

- [`03_train_1gpu.slurm`](https://github.com/gsbdarc/marlowe-hackathon/blob/main/slurm/marlowe/03_train_1gpu.slurm){target="_blank"}: one H100
- [`04_train_8gpu.slurm`](https://github.com/gsbdarc/marlowe-hackathon/blob/main/slurm/marlowe/04_train_8gpu.slurm){target="_blank"}: all eight H100s on one node, sharded with FSDP2
- [`05_train_2node.slurm`](https://github.com/gsbdarc/marlowe-hackathon/blob/main/slurm/marlowe/05_train_2node.slurm){target="_blank"}: 16 H100s across two nodes, with resume points
