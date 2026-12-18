# Fine-Tuning a Local Model on One Yen H200

This guide fine-tunes Kev-4B, a 4-billion-parameter open model, on one [H200 GPU on the Yens](/_user_guide/using_gpu/). The example task is reading SEC 8-K filings about executive changes and deciding what happened to the company's CEO: whether the CEO left, why, and whether the change was announced in advance. The model trains for three full passes over more than 54,000 filings labeled by a much larger hosted model.

Everything runs on Stanford systems, and no filing is sent to an outside service, so the same setup works for data whose license or data use agreement keeps it at Stanford.

Check your data license

Many data licenses restrict machine learning use on their own terms. Review your data agreement before training a model on [licensed data](/_policies/security/#licensed-data), and contact the [DAG team at the Research Hub](https://gsbresearchhub.stanford.edu/support-units/data-acquisition-and-governance) with licensing questions.

If you are new to fine-tuning, start with our earlier post, [Fine-Tuning Open Source Models](/blog/2025/11/07/fine-tuning-open-source-models/). It covers LoRA, data formats and when fine-tuning is worth it, using a cloud service for the training step. This guide runs the training on the Yens instead.

## Background

### The Task

When a public company's CEO changes, the company reports it in a Form 8-K under **Item 5.02**, the item for departures and appointments of directors and officers. Most Item 5.02 filings are about someone else, such as a new director, a CFO who retires, or a change in pay, and the ones about the CEO rarely say why the CEO left.

For example, a [Xponential Fitness 8-K filed in May 2025](https://www.sec.gov/Archives/edgar/data/1802156/000119312525120372/d830201d8k.htm) reports that the CEO plans to retire for health reasons and will stay on until a successor is found.

The model reads the Item 5.02 text of a filing like this one and answers three questions with fixed answers:

- **Q1. Status.** What happens to the CEO? There are eight options: not a CEO change, temporary leave, becomes executive chair, becomes non-executive chair, stays as a director only, takes another role at the company, leaves the company entirely, or an interim CEO steps aside.
- **Q2. Why.** If the CEO is leaving, why, judging only from the filing? There are eight options: died, illness, pushed out over performance, dismissed over legal or policy violations, retired, new job, other, or no reason given.
- **Q3. Future.** Was the change announced in advance? The answer is yes or no.

For the Xponential filing, the answers are:

- **Q1. Status.** *Leaves the company entirely*, since the CEO is giving up both the CEO role and the board seat.
- **Q2. Why.** *Illness*, since the filing says the CEO is retiring due to health reasons.
- **Q3. Future.** *Yes*, since the CEO stays on until a successor is found.

### The Models

Both models in this guide are **System One** models, a type of model defined by TypeSafe, the company that makes [**Jev**](https://docs.typesafe.ai/concepts/system-one). A System One model answers questions about a document by giving a probability for every possible answer, instead of writing a reply. You send it the document, called the **state**, and a set of questions with fixed answers.

Each question has a type:

- **Choice** asks the model to pick one of a set of named options. Q1 (status) and Q2 (why) are Choice questions.
- **Noul** is a yes-or-no question, and the model gives the probability of yes. Q3 (future) is a Noul question.
- **Score** places the document on ordered levels, such as low, medium and high. This guide does not use it.

A probability near 100% means the model is sure. Lower ones point to the filings worth checking by hand.

The model this guide trains is [Kev-4B](https://huggingface.co/jaredpalmer/kev-4b), an open System One model that you can run yourself. Code written to send requests to Jev can send them to Kev unchanged. It has three parts:

- a backbone, [Qwen3.5-4B-Base](https://huggingface.co/Qwen/Qwen3.5-4B-Base), with 4.2 billion weights,
- a LoRA adapter trained on top of the backbone,
- a small answer head that scores each option.

This guide does a **full fine-tune** starting from Kev-4B: every weight in the model trains, not only the adapter.

### The Data

The labels come from Jev, which answered the three questions for every Item 5.02 filing from 2004 to 2026. This is [knowledge distillation](https://arxiv.org/abs/2402.13116): a large model teaches a smaller one a specific task, with Jev as the teacher and the local model as the student. The student trains on Jev's probability for every option, not only its top answer, so it also learns which filings are close calls, a variant called soft-label distillation.

For the Xponential filing, the state is its Item 5.02 text:

The state

Xponential Fitness, Inc.\
Form 8-K filed 2025-05-15, Item 5.02

On May 15, 2025, Xponential Fitness, Inc. (the “Company”) announced that Mark King, the Company’s Chief Executive Officer (“CEO”) and a member of the Company’s board of directors (the “Board”), has informed the Company’s Board that he intends to retire as the Company’s CEO and as a Director due to health reasons. Mr. King will continue to serve as the Company’s CEO throughout the search process for a successor until his retirement.

Jev labeled it with these probabilities:

- **Q1. Status.** 94% that the CEO leaves the company entirely, 3% that the CEO stays in another role, and the rest spread over the other options.
- **Q2. Why.** 82% illness and 18% voluntary retirement. The filing says both: the CEO intends to retire, due to health reasons.
- **Q3. Future.** 76% that the change was announced in advance.

The filings are split by year, so every test filing is later than anything the model trained on:

| File             | Filings | CEO changes (Q1) | Filing years | Used for                                   |
| ---------------- | ------- | ---------------- | ------------ | ------------------------------------------ |
| `train.jsonl`    | 54,426  | 27,213           | 2004 to 2018 | training                                   |
| `valid.jsonl`    | 2,000   | 1,019            | 2019 to 2021 | choosing settings, such as how many epochs |
| `test1000.jsonl` | 1,000   | 700              | 2022 to 2026 | reporting the final score                  |

The CEO changes (Q1) column counts the filings where Jev's answer to Q1 (status) is one of the seven options in which the CEO leaves or steps away from the role. Among all Item 5.02 filings, CEO changes are rare: about 13% of them. We balanced the classes for Q1 (status), so half the training filings and about half the validation filings are CEO changes, as the table shows. The test file has more, about 70%, so that the rarer kinds of CEO change have enough filings to score. Training uses every training filing and all three questions.

The scores in [Results](#results) are **Q1 (status) agreement on CEO changes**:

- **Which question:** we present the fine-tuning results for Q1 (status), the hardest of the three questions. Before any training, Kev-4B already agreed with Jev on most CEO changes for Q2 (why, 83%) and Q3 (future, 89%), but on only 59% for Q1, so Q1 is where fine-tuning has the most to add. Models, large ones especially, often do well on a task without fine-tuning, and it pays off where they fall short.
- **Which filings:** the filings in the CEO changes column: the test filings for the reported score, and the validation filings for choosing a checkpoint. The task is telling apart what happened to a CEO who changed, and only these filings measure that. The rest have Jev's answer *not a CEO change*, and their records carry only Q1, since Q2 and Q3 mean nothing when the CEO stays.
- **What counts as right:** the option the model rates most likely is the same as Jev's. A score of 0.87 means the model agrees with Jev on 87% of those filings. Jev's answers stand in for the right answers here; there is no hand-checked answer key.

This is the Xponential filing's record. `state` is the text the model reads, and each question lists its options in `criteria` and Jev's probability for each option in `target`:

The Xponential record

```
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
      "label": "the CEO is leaving the company entirely (including death)",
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
      "label": "the departing CEO left because of illness",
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
      "label": true,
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
- **`label`:** a single answer per question, such as Jev's top option. Training on labels alone is hard-label distillation: the student learns what the teacher picked but not how sure it was. This guide trains on `target` instead. The record still has a `label`, set to Jev's top option, because Kev's loader expects one on every question.
- **`future`:** a Noul question, so its options are true and false.

## Setup

### Clone the Repository

Start on an interactive Yen node, clone the repository into your [project directory](/_user_guide/storage/#project-directory), and point `PROJECT` at it. If you don't have one, request it with the [Project Space Request Form](https://darc.stanford.edu/yenstorage).

Clone the repository into your project directory

```
cd /yen/projects/students/<your-project-dir>
git clone https://github.com/gsbdarc/local-finetune.git
cd local-finetune
mkdir -p logs        # Slurm writes job logs here, so it must exist before sbatch
export PROJECT=$PWD
source env.sh
```

### Storage

Your home directory (`/home/users/$USER`) is limited to 80 GB. Kev's environment, the models and the training runs together are well over that, so this guide keeps its files in your faculty or student project space on the Yens and on scratch.

- **[Faculty or student project space](/_user_guide/storage/#project-directory)** (`/yen/projects/...`) is backed up and can be shared with collaborators, so it holds what is slow to rebuild or cannot be replaced: the environment, the data and the results.
- **[Scratch](/_user_guide/storage/#per-user-scratch)** (`/scratch/users/$USER`) has much more room but is not backed up, and files older than 90 days are deleted at each scheduled downtime. It holds what can be downloaded or made again: the models, the caches and the training runs.

See [Storage on the Yens](/_user_guide/storage/) for the details. In the repository you cloned, [`env.sh`](https://github.com/gsbdarc/local-finetune/blob/main/env.sh) sets every path and cache location, so each file goes here:

| What                                          | Where                                                                           |
| --------------------------------------------- | ------------------------------------------------------------------------------- |
| Kev's code and Python environment, about 8 GB | your project directory                                                          |
| Training, validation and test files           | your project directory                                                          |
| Scored answers                                | your project directory                                                          |
| Model weights, about 17 GB                    | `/scratch/users/$USER`                                                          |
| Training runs and checkpoints, tens of GB     | `/scratch/users/$USER` (copy the checkpoint you keep to your project directory) |
| Caches (Hugging Face, Triton, uv, CUDA)       | `/scratch/users/$USER`                                                          |

[Python environments](/_user_guide/python_envs/) cannot be moved once built: the environment's scripts record the path they were built at. Build it where it will stay, in your project space.

Every job in the repository sources `env.sh` first.

### Run the Setup

[`setup.sh`](https://github.com/gsbdarc/local-finetune/blob/main/setup.sh) does the one-time setup and skips anything already in place. Run it in the same terminal where you sourced `env.sh`:

Build the environment and download the models

```
bash setup.sh
```

It does two things:

- **Builds Kev's Python environment** in your project space, about 8 GB. It installs [uv](https://docs.astral.sh/uv/), which is not on the Yens, and clones Kev at a tested commit.
- **Downloads Kev-4B and its base model**, Qwen3.5-4B-Base, to scratch, about 17 GB. Both are public, so no Hugging Face token is needed. When scratch is cleaned and the models are gone, run `bash setup.sh` again.

Kev-4B is released as a LoRA adapter, and a full fine-tune starts from full weights, so fold the adapter into its base model once. This runs as a batch job and writes about 8 GB to scratch:

Merge Kev-4B's adapter into full weights

```
sbatch slurm/00_merge.slurm
```

## Training

### The Training Job

Training changes the model a little at a time, in thousands of small updates called **optimizer steps**. In each step, the model answers a few filings, the trainer measures how far its probabilities are from Jev's `target`, and the optimizer adjusts every weight to bring them closer. The trainer is Kev's own, `kev.train`: a PyTorch training loop built on Hugging Face Transformers, with the AdamW optimizer.

`slurm/01_train.slurm` trains for three epochs:

slurm/01_train.slurm

```
#!/bin/bash
#SBATCH -J train
#SBATCH -p gpu
#SBATCH -G 1
#SBATCH -C GPU_MODEL:H200
#SBATCH -c 24
#SBATCH --mem=92G
#SBATCH -t 1-0
#SBATCH -o logs/%x-%j.out

set -euo pipefail
source env.sh                        # paths and caches; see env.sh
if [ "${WANDB:-0}" = 1 ]; then       # WANDB=1 sbatch ... also sends the loss to Weights & Biases
  WANDB_MODE=online $PY scripts/wandb_watch.py --log logs/train-$SLURM_JOB_ID.out --name epochs3 &
fi

cd $KEV_HOME/kev
ARGS=(
  --data $CLASS_DATA/train.jsonl                 # the training filings
  --base Qwen/Qwen3.5-4B-Base                    # the backbone Kev-4B is built on
  --init_from $SCRATCH/kev-4b-full/checkpoint    # start from Kev-4B, merged into full weights by 00_merge.slurm
  --full_ft 1                                    # train every weight, not only the adapter
  --weights_dtype bf16 --dtype bf16              # 16-bit weights and math on the GPU
  --checkpointing 1                              # use less GPU memory, at the cost of slower steps
  --device cuda
  --lr 2e-5                                      # learning rate, a tenth of Kev's default
  --batch 1 --accum 16                           # one filing at a time, 16 filings per optimizer step
  --max_state 11008                              # longest filing kept, in tokens; fits all of them
  --epochs 3                                     # three passes over the training filings
  --out $RUNS/epochs3                            # where the final model goes
  --resume 1 --save_every_steps 3402             # write a resume point every epoch (54,426 / 16 = 3,402 steps)
  --snapshot_fractions 0.333333,0.666667         # also keep a loadable checkpoint after epochs 1 and 2
)
$PY -m kev.train "${ARGS[@]}"
```

Submit the training job

```
sbatch slurm/01_train.slurm
```

These are the choices we made for the training job. They are not tuned or optimal, only reasonable starting points. To try other settings, train with them and compare the scores on the validation filings. Trying many settings this way and keeping the best is called hyperparameter optimization; here each try is a full training run of about 17 hours. Our choices:

- **One H200** (`-C GPU_MODEL:H200`). This sends the job to `yen-gpu4`, the only Yen node with H200s. The job uses one of its two GPUs: they are not connected by NVLink, and copying gradients between them over PCIe at every step would be too slow. One H200 has 141 GB of GPU memory, which is enough for this model. See [Using GPUs on the Yens](/_user_guide/using_gpu/) for the other GPU types and the [Slurm partition limits](/_user_guide/slurm/) for the `gpu` partition.
- **24 CPUs and 92 GB of memory** (`-c 24 --mem=92G`). A full fine-tune on one GPU keeps the bf16 weights on the GPU and the fp32 master weights and optimizer state in the node's main memory. The run peaked at 70 GB of host memory and 22 GB of GPU memory, and 92 GB leaves room above that. The `gpu` partition allows at most 4,000 MB of memory per CPU, so 92 GB takes 24 CPUs.
- **16 filings per step** (`--batch 1 --accum 16`). Each update adds up the gradients from 16 filings (`--accum 16`), which points the weights in a steadier direction than a single filing would. The model reads those 16 one at a time (`--batch 1`), so there is no padding. The filings range from a median of 385 tokens to about 11,000, and reading several at once would mean padding each short filing to the length of the longest one, which wastes GPU memory.
- **Less GPU memory, slower steps** (`--checkpointing 1`). To work out each update, the trainer needs the intermediate results from every layer of the model. By default it keeps all of them in GPU memory. With this setting it keeps only some and works the rest out again when it needs them, which uses much less GPU memory but makes each step slower, typically by 20 to 30 percent. We kept it from setups written for 80 GB GPUs. On the H200 this run used 22 GB of its 141 GB, so it may train faster with `--checkpointing 0`.
- **A learning rate of 2e-5** (`--lr 2e-5`). The learning rate sets how big each update to the weights is. Kev's default, `2e-4`, is ten times larger, a size that is common when only a small adapter trains. In a full fine-tune every weight in the model changes, and updates that large could erase what the model already learned, so we use a smaller rate. The rate also changes during training: it starts low, climbs to `2e-5` over the first 10% of steps, then falls back toward zero by the end.
- **Three epochs** (`--epochs 3`). An **epoch** is one pass over all 54,426 training filings, which at 16 filings per step is about 3,400 steps. More epochs let the model learn more from the same data, but past some point it starts to memorize the training filings and does worse on new ones. `--snapshot_fractions 0.333333,0.666667` keeps a full, loadable copy of the model at one third and two thirds of the way through training, which is after epochs 1 and 2. These go in `$RUNS/epochs3-snapshots`, and the final model goes in `$RUNS/epochs3`, so you can score all three on the validation filings and see where that point is.
- **Every filing** (`--max_state 11008`). It sets the longest filing, in tokens, that the trainer keeps. Kev's default is 384 tokens, which would drop about half the filings. The longest training filing is 10,815 tokens, so 11,008 keeps all of them.
- **A resume point each epoch** (`--save_every_steps 3402`). One epoch is 3,402 steps, and the resume point lets a run that hits the time limit continue.

One H200 trains about 2.7 filings a second, so a step takes about 6 seconds, an epoch about 5.5 hours, and the three epochs about 17 hours.

Jobs on the `gpu` partition stop after one day (`-t 1-0`). Three epochs of this data fit in that, but more data or more epochs may not. If a run hits the limit, submit `sbatch slurm/01_train.slurm` again with the same settings, and it continues from the last resume point in `$RUNS/epochs3/resume`. Training done since that point is lost.

### Watching the Job

Check the job and follow its log

```
squeue --me
tail -f logs/train-<jobid>.out
```

To see the seconds per step and the projected hours per epoch, run `step_times.py` on the run folder:

Seconds per step and hours per epoch

```
source env.sh
$PY scripts/step_times.py $RUNS/epochs3
```

To follow the loss and GPU use as charts, submit with `WANDB=1 sbatch slurm/01_train.slurm`. The job then also starts `scripts/wandb_watch.py`, which reads the loss from the training log and sends it to [Weights & Biases](https://wandb.ai) (W&B), a website that records each training run and puts runs side by side. Because the script runs on the GPU node, W&B also records the GPUs' use and memory. It needs a free W&B account, with its key set once through `$KEV_HOME/kev/.venv/bin/wandb login`. Never commit the key to a repository.

This is the training loss of our run, the same numbers the script sends to W&B. The loss falls fastest in the first epoch, and drops a little at the start of each later epoch, when the model sees the same filings again.

### Results

Each score is Q1 (status) agreement on CEO changes, described under [The Data](#the-data). The first point is the starting point: Kev-4B as released, before any of the training in this guide.

Agreement on each kind of CEO change, before training and after epoch 3:

| Jev's answer to Q1          | Test filings | Kev-4B as released | After epoch 3 |
| --------------------------- | ------------ | ------------------ | ------------- |
| Leaves the company entirely | 206          | 0.204              | 0.917         |
| Becomes non-executive chair | 48           | 0.583              | 0.833         |
| Temporary leave             | 40           | 0.700              | 0.775         |
| Other role at the company   | 142          | 0.718              | 0.852         |
| Becomes executive chair     | 86           | 0.756              | 0.930         |
| Director only               | 79           | 0.797              | 0.797         |
| Interim CEO steps aside     | 99           | 0.848              | 0.869         |

The released model was weakest when the CEO leaves the company entirely: it agreed with Jev on only 1 in 5 of those filings, and training raised that to more than 9 in 10. After training, the hardest kinds are a temporary leave and a CEO who stays on only as a director.

Most of the improvement happens in the first epoch, and epochs 2 and 3 add a few points. We picked epoch 3 by comparing the checkpoints on the validation filings, where it also scored best. On the test filings, epoch 3 agrees with Jev on 87% of CEO changes, up from 59% before training.

For the [Xponential filing](#the-task) from the start of this guide, each row takes the option Jev rated most likely for one question, and shows how much probability each model gives that option:

| Question   | Jev's top option            | Jev | Kev-4B before training | Kev-4B after training |
| ---------- | --------------------------- | --- | ---------------------- | --------------------- |
| Q1. Status | Leaves the company entirely | 94% | 6%                     | 63%                   |
| Q2. Why    | Illness                     | 82% | 59%                    | 85%                   |
| Q3. Future | Yes                         | 76% | 66%                    | 79%                   |

Before training, Kev-4B already got the reason and the timing, but gave leaving the company its lowest probability of the eight Q1 options. After training, it is the option Kev-4B rates most likely, as Jev does.

`slurm/02_score.slurm` serves a model on one GPU, answers the filings with it, and scores the answers against Jev's. The end-of-epoch snapshots are in `$RUNS/epochs3-snapshots`:

Score Kev-4B as released, the final checkpoint, and each epoch

```
sbatch slurm/02_score.slurm jaredpalmer/kev-4b@v1.0 released
sbatch slurm/02_score.slurm $RUNS/epochs3 epochs3
ls $RUNS/epochs3-snapshots
sbatch slurm/02_score.slurm $RUNS/epochs3-snapshots/step-<N>/checkpoint epoch1
```

The job scores the test filings. To score the validation filings instead, add `valid` as a third argument.

Choose on validation, report on test

Pick the checkpoint by its validation score, then report its test score. Picking by test score makes the model look better on new filings than it will be.

## Running It on Your Own Data

To fine-tune on your own task, put your own `train.jsonl`, `valid.jsonl` and `test1000.jsonl` in `$PROJECT/data`, one filing or document per line in the [record format above](#the-data). Each question needs its options in `criteria` and a probability for each option in `target`; a hand label puts 1.0 on one option and 0.0 on the rest. Kev's loader also expects a `label` on each question, so set it to the option with the highest probability. When a question has a `target`, Kev's trainer learns from the `target` and ignores the `label`.

## Scaling

To train across several GPUs or several nodes, use [Marlowe](https://docs.marlowe.stanford.edu/), which has nodes of eight H100s connected with NVLink. The [Marlowe GPU hackathon](https://gsbdarc.github.io/marlowe-hackathon/) has Slurm jobs for the same full fine-tune on Marlowe:

- [`03_train_1gpu.slurm`](https://github.com/gsbdarc/marlowe-hackathon/blob/main/slurm/marlowe/03_train_1gpu.slurm): one H100
- [`04_train_8gpu.slurm`](https://github.com/gsbdarc/marlowe-hackathon/blob/main/slurm/marlowe/04_train_8gpu.slurm): all eight H100s on one node, sharded with FSDP2
- [`05_train_2node.slurm`](https://github.com/gsbdarc/marlowe-hackathon/blob/main/slurm/marlowe/05_train_2node.slurm): 16 H100s across two nodes, with resume points
