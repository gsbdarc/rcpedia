---
description: "Submit and manage batch jobs on the yen-slurm cluster at Stanford GSB: writing sbatch scripts, choosing a partition, and monitoring the queue."
---


# Yen Slurm
You may be used to using a job scheduler on [other Stanford compute resources](https://srcc.stanford.edu/systems){:target="_blank"} (e.g. Sherlock, etc.) or servers from other institutions. However, the Yen servers have traditionally run without a scheduler in order to make them more accessible and intuitive to our users. The ability to log onto a machine with considerably more resources than your laptop and immediately start running scripts as if it was still your laptop has been very popular with our users. This is the case on `yen1`, `yen2` and `yen3`.

!!! note
    Take a look [here](/_getting_started/yen-servers/){:target="_blank"} to see more details about the Yen hardware.

The downside of this system is that resources can be eaten up rather quickly by users and you may find a particular server to be "full". To combat this, we have implemented the Slurm scheduler on our `yen-slurm` servers. For users familiar with scheduler systems, this should be a seamless transition. For those unfamiliar, this page will help you learn how to get started.

## Schedule Jobs on the Yens
!!! tip
    [Watch](https://drive.google.com/file/d/1Zqn6PUoR4ZnH0An4fCAe7_MwKhHFwCFZ/view?usp=sharing){:target="_blank"} this Hub How-To presentation on using the Slurm scheduler to run parallel jobs on `yen-slurm`.

`yen-slurm` is a computing cluster offered by the Stanford Graduate School of Business. It is designed to give researchers the ability to run computations that require a large amount of resources without leaving the environment and filesystem of the interactive Yens.

<div class="row">
    <div class="col-lg-12">
      <H1> </H1>
    </div>
  </div>
  <div class="row">
    <div class="col-lg-12">
     <div class="fontAwesomeStyle"><i class="fas fa-tachometer-alt"></i> Current yen-slurm cluster configuration</div>
<iframe class="airtable-embed" src="https://airtable.com/embed/shr4Dm4JOF5IFg5I9?backgroundColor=purple" frameborder="0" onmousewheel="" width="100%" height="533" style="background: transparent; border: 1px solid #ccc;"></iframe>
   </div>
    <div class="col col-md-2"></div>
  </div>

The `yen-slurm` cluster has 14 nodes (including 4 GPU nodes) with a total of 3,200 available CPU cores, 15.1 TB of memory, and 14 NVIDIA GPU's.

## What Is A Scheduler?

The `yen-slurm` cluster can be accessed by the [Slurm Workload Manager](https://slurm.schedmd.com/){:target="_blank"}. Researchers can submit jobs to the cluster, asking for a certain amount of resources (CPU, Memory, and Time). Slurm will then manage the queue of jobs based on what resources are available. In general, those who request less resources will see their jobs start faster than jobs requesting more resources.

## Why Use A Scheduler?

A job scheduler has many advantages over the directly shared environment of the interactive Yens:

* Run jobs with a guaranteed amount of resources (CPU, Memory, Time)
* Setup multiple jobs to run automatically
* Run jobs that exceed the [community guidelines on the interactive nodes](/_policies/user_limits/){:target="_blank"}
* Gold standard for using high-performance computing resources around the world

## How Do I Use The Scheduler?

First, you should make sure your process can run on the interactive Yen command line. We've written a guide on migrating a process from [JupyterHub to `yen-slurm`](/_user_guide/migrating_from_jupyter/){:target="_blank"}. [Virtual Environments](/_user_guide/python_envs/){:target="_blank"} will be your friend here.

Once your process is capable of running on the interactive Yen command line, you will need to create a Slurm script. This script has two major components:

* Metadata around your job, and the resources you are requesting
* The commands necessary to run your process

Here's an example of a submission Slurm script, `my_submission_script.slurm`:

```slurm title="Slurm script"
#!/bin/bash

#SBATCH -J yahtzee
#SBATCH -o rollcount.csv
#SBATCH -c 1
#SBATCH -t 10:00
#SBATCH --mem=100G

python3 yahtzee.py 100000
```

The important arguments here are that you request:

* `SBATCH -c` is the number of CPUs
* `SBATCH -t` is the amount of time for your job
* `SBATCH --mem` is the amount of total memory

Once your Slurm script is written, you can submit it to the server by running `sbatch my_submission_script.slurm`.

## How Do I View My Job Status?

You can look at the current job queue by running `squeue`:

```{.yaml .no-copy title="Terminal Output"}
USER@yen1:~$ squeue
             JOBID PARTITION     NAME     USER ST       TIME  NODES NODELIST(REASON)
              1043    normal    a_job    user1 PD       0:00      1 (Resources)
              1042    normal    job_2    user2  R    1:29:53      1 yen11
              1041    normal     bash    user3  R    3:17:08      1 yen11
```

Jobs with state (ST) R are running, and PD are pending. Your job will run based on this queue.

## Submit Your First Job To Run On Yen Slurm

### Example Script

=== "R"
    ```R linenums="1" title="hello.R"
    print('Hello!')
    ```

    This one-liner script can be run with `Rscript hello.R`.

=== "Python"
    ```py linenums="1" title="hello.py"
    print('Hello!')
    ```

    This one-liner script can be run with `python hello.py`.

=== "Julia"
    ```julia linenums="1"  title="hello.jl"
    println("Hello!")
    ```

    This one-liner script can be run with `julia hello.jl`.

=== "Matlab"
    ```matlab linenums="1"  title="hello.m"
    function hello()
        fprintf('Hello!');
    end
    ```

=== "SAS"
    ```sas linenums="1" title="hello.sas"
    %put Hello!;
    ```

=== "Stata"
    ```stata linenums="1" title="hello.do"
    display "Hello!"
    ```

However, we will run it via the Slurm scheduler on the yen-slurm cluster.

=== "R"
    ```bash linenums="1" title="hello.slurm"
    #!/bin/bash

    # Example of running R script in a batch mode

    #SBATCH -J hello
    #SBATCH -p normal
    #SBATCH -c 1                            # one CPU core
    #SBATCH -t 10:00
    #SBATCH -o hello-%j.out
    #SBATCH --mail-type=ALL
    #SBATCH --mail-user=your_email@stanford.edu

    # Load software
    module load R

    # Run R script
    Rscript hello.R
    ```

=== "Python"
    ```bash linenums="1" title="hello.slurm"
    #!/bin/bash

    # Example of running python script in a batch mode

    #SBATCH -J hello
    #SBATCH -p normal
    #SBATCH -c 1                            # one CPU core
    #SBATCH -t 10:00
    #SBATCH -o hello-%j.out
    #SBATCH --mail-type=ALL
    #SBATCH --mail-user=your_email@stanford.edu

    # Run python script
    python3 hello.py
    ```

=== "Julia"
    ```bash linenums="1"  title="hello.slurm"
    #!/bin/bash

    # Example of running a single Julia run

    #SBATCH -J hello
    #SBATCH -p normal
    #SBATCH -c 1                              # one core per task
    #SBATCH -t 1:00:00
    #SBATCH -o hello-%j.out
    #SBATCH --mail-type=ALL
    #SBATCH --mail-user=your_email@stanford.edu

    # Load software
    module load julia

    # Run Julia script
    julia hello.jl
    ```
=== "Matlab"
    ```bash linenums="1" title="hello.slurm"
    #!/bin/bash

    # Hello world Matlab script with Slurm

    #SBATCH -J hello
    #SBATCH -p normal
    #SBATCH -c 1                              # one core per task
    #SBATCH -t 1:00:00
    #SBATCH -o hello-%j.out
    #SBATCH --mail-type=ALL
    #SBATCH --mail-user=your_email@stanford.edu

    # Load software
    module load matlab

    # Run hello world script
    matlab -batch "hello()"
    ```

=== "SAS"
    ```bash linenums="1" title="hello.slurm"
    #!/bin/bash
    
    # Hello world SAS script with Slurm
    
    #SBATCH -J hello
    #SBATCH -p normal
    #SBATCH -c 1                              # one core per task
    #SBATCH -t 1:00:00
    #SBATCH -o hello.log
    #SBATCH --mail-type=ALL
    #SBATCH --mail-user=your_email@stanford.edu
    
    # Load software
    module load sas
    
    # Run hello world script
    sas hello.sas
    ```

=== "Stata"
    ```bash linenums="1" title="hello.slurm"
    #!/bin/bash

    # Hello world Stata script with Slurm

    #SBATCH -J hello
    #SBATCH -p normal
    #SBATCH -c 1                              # one core per task
    #SBATCH -t 1:00:00
    #SBATCH -o hello.log
    #SBATCH --mail-type=ALL
    #SBATCH --mail-user=your_email@stanford.edu

    # Load software
    module load stata

    # Run hello world script
    stata -b do hello.do
    ```

Then run it by submitting the job to the Slurm scheduler with:
```title="Terminal Command"
sbatch hello.slurm
```

You should see a similar output:

```{.yaml .no-copy title="Terminal Output"}
Submitted batch job 44097
```

Monitor your job:
```bash title="Terminal Command"
squeue
```

## Best Practices

### Using Python Virtual Environment In Slurm Scripts
We can also employ a virtual Python enviuronment using `venv` instead of the system's `python3` when running scripts via Slurm.

For example, let's say you've created a virtual Python environment using the process described on [this page](/_user_guide/python_envs/){:target="_blank"} that is located in your home directory at `/zfs/home/users/SUNetID/venv/`. You can modify your Slurm script to use this `venv` environment:

```slurm title="python-job-venv.slurm"
#!/bin/bash

# Example of running python script

#SBATCH -J my-job
#SBATCH -p normal,dev
#SBATCH -c 1                            # CPU cores (up to 512 on normal partition)
#SBATCH -t 5:00
#SBATCH -o output-%j.out
#SBATCH --mail-type=ALL
#SBATCH --mail-user=your_email@stanford.edu

# Activate venv 
source /zfs/home/users/SUNetID/venv/bin/activate

# Run python script
python myscript.py
``` 

In the above Slurm script, we first activate the `venv` environment and then execute the python script using `python` in the active environment. You can [create your own `venv` environment](/_user_guide/python_envs/){:target="_blank"} and then activate it within your Slurm script in the same manner.

### Use All Of The Resources You Request

The Slurm scheduler keeps track of the resources you request, and the resources you use. Frequent under-utilization of CPU and Memory will affect your future job priority. You should be confident that your job will use all of the resources you request. It's recommended that you run your job on the interactive Yens, and [monitor resource usage](/_user_guide/monitor_usage/){:target="_blank"} to make an educated guess on resource usage.

### Restructure Your Job Into Small Tasks

Small jobs start faster than big jobs. Small jobs likely finish faster too. If your job requires doing the same process many times (i.e. OCR'ing many PDFs), it will benefit you to setup your job as many small jobs. Check [this page on Slurm job arrays](/_user_guide/job_arrays/){:target="_blank"} to find an example of how to set this paradigm up.

## Tips And Tricks

### Current Partitions And Their Limits

Run `sinfo -o "%P %D %N"` in a terminal to see available partitions:

```{.yaml .no-copy title="Terminal Output"}
USER@yen1:~$ sinfo -o "%P %D %N"
normal* 10 yen[10-16,20-22]
dev 10 yen[10-16,20-22]
long 10 yen[10-16,20-22]
gpu 4 yen-gpu[1-4]
```

The first column PARTITION lists all available partitions. Partitions are the logical subdivision
of the `yen-slurm` cluster. The `*` denotes the default partition.

The four partitions have the following limits:

| Partition      | CPU Limit Per User | Memory Limit (MB)      | Memory Limit (GB)     | Jobs Per User (running / queued) | Time Limit (default)  |
| -------------- | :----------------: | :--------------------: | :-------------------: | :------------------------------: | :-------------------: |
|  normal        |    1024            |  3072000               | 3000                  | 150 / 1024                       | 2 days  (2 hours)     |
|  long          |    384             |  2048000               | 2000                  | 50 / 100                         | 7 days (2 hours)      |
|  dev           |    2               |  48000                 | 46                    | 2 / 2                            | 2 hours (1 hour)      |
|  gpu           |    no cap          |  no cap                | no cap                | 5 / 20                           | 1 day (2 hours)       |

The `long` partition also caps all users combined at 1,200 CPUs and 5,500 GB of memory, so a `long` job can wait in the queue even when there are idle cores.

The `gpu` partition limits GPUs instead of CPUs and memory: each user can have up to 4 GPUs at once, and every job must request at least one GPU (`-G 1`).

The default unit for memory allocation in Slurm is Megabytes (MB).
You can request memory using either of the following flags:

- `--mem=<size>`: Requests the total amount of memory per node.
- `--mem-per-cpu=<size>`: Requests the amount of memory per allocated CPU (Slurm multiplies this by the number of CPUs you request).

If you don't request memory, your job gets 4,000 MB per CPU (3,000 MB on `gpu`). A job can have at most 24,000 MB per CPU (4,000 MB on `gpu`). If you ask for more memory than that, Slurm adds CPUs to your job to cover it: `-c 1 --mem=100G` on `normal` runs with 5 CPUs, and those CPUs count toward your CPU limit.

!!! note
    Memory values must be whole integers — Slurm does not accept decimals. Keep in mind that `3000G` is slightly **less than 3TB** so you can't request `--mem=3T`.

Valid units:

- `M` or `MB` = Megabytes (default)
- `G` or `GB`  = Gigabytes (`1G = 1024M`)
- `T` or `TB` = Terabytes (`1T = 1024G`)

!!! warning "Memory and Core Matching"
    - If you request `--mem=3000G`, your job can only run on **yen16**, the one node with that much RAM. It has **128 cores**.
    - Jobs with `-c 512` will be placed on large-core nodes, but those only have **up to 1.5 TB of RAM**, so they can't handle 3T RAM jobs.
    - Both requests for either `--mem=3000G` or `-c 512` will require a full node and will wait in the queue until that node is empty which might take a very long time depending on what other jobs are in the queue at the moment. 

You can see the node's memory (`mem` value) and cores (`CPUTot` value) with:
```bash title="Terminal Input"
scontrol show nodes
```

You can submit to the `dev` partition by specifying:

```slurm title="Slurm argument"
#SBATCH --partition=dev
```

Or with a shorthand:

```slurm title="Slurm argument"
#SBATCH -p dev
```

If you don’t specify the partition in the submission script, the job is queued in the `normal` partition. To request a particular partition, for example, `long`, specify `#SBATCH -p long` in the Slurm submission script. You can specify more than one partition if the job can be run on multiple partitions (i.e. `#SBATCH -p normal,dev`).

To see more details about each of the partition limits, run:

```bash title="Terminal Input"
sacctmgr show qos [partition]
```
where `partition` argument is optional and will filter the output for that `partition` only.

The output table will have columns such as `MaxTRESPU` which lists the most CPUs, memory, and GPUs one user can have across all their running jobs, `MaxJobsPU` which lists the maximum number of jobs that can be running for a user, `MaxSubmitPU` which lists the number of jobs that a user can have in the partition queue (running and pending), and `GrpTRES` which caps the whole partition across all users.

### How Do I Check How Busy Yen Slurm Is?

You can pass format options to the `sinfo` command as follows:

```{.yaml .no-copy title="Terminal Output"}
USER@yen1:~$ sinfo --format="%m | %C"
MEMORY | CPUS(A/I/O/T)
257360+ | 2312/888/0/3200
```

where MEMORY outputs the minimum size of memory of the `yen-slurm` cluster node in megabytes (256 GB) and CPUS(A/I/O/T) prints the number of CPU's that are allocated / idle / other / total.
For example, if you see `2312/888/0/3200` that means 2,312 CPU's are allocated, 888 are idle (free) out of 3,200 CPU's total.

You can also run `checkyens` and look at the last line for summary of all pending and running jobs on `yen-slurm`.

```{.yaml .no-copy title="Terminal Output"}
USER@yen1:~$ checkyens
Enter checkyens to get the current server resource loads. Updated every minute.
yen1 :  5 Users | CPU [                     0%] | Memory [##                  11%] | updated 2026-04-01-09:44:00
yen2 :  3 Users | CPU [                     0%] | Memory [##                  13%] | updated 2026-04-01-09:44:00
yen3 :  2 Users | CPU [                     0%] | Memory [######              33%] | updated 2026-04-01-09:44:00
yen-slurm : 231 jobs, 394 pending | 2016 CPUs allocated (70%) | 8978G Memory Allocated (71%) | updated 2026-04-01-09:44:02
```

### When Will My Job Start?

You can ask the scheduler using `squeue --start`, and look at the `START_TIME` column.

```{.yaml .no-copy title="Terminal Output"}
USER@yen1:~$ squeue --start

JOBID PARTITION     NAME     USER ST          START_TIME  NODES SCHEDNODES           NODELIST(REASON)
112    normal yahtzeem  astorer PD 2020-03-05T14:17:40      1 yen11                (Resources)
113    normal yahtzeem  astorer PD 2020-03-05T14:27:00      1 yen11                (Priority)
114    normal yahtzeem  astorer PD 2020-03-05T14:37:00      1 yen11                (Priority)
115    normal yahtzeem  astorer PD 2020-03-05T14:47:00      1 yen11                (Priority)
116    normal yahtzeem  astorer PD 2020-03-05T14:57:00      1 yen11                (Priority)
117    normal yahtzeem  astorer PD 2020-03-05T15:07:00      1 yen11                (Priority)
```

!!! note
    The start times in the `squeue --start` output tend to be conservative and are based on the max duration of every job in the queue. Thus, it is likely that the job you just submitted will start sooner than the predicted time.

### How Do I Cancel My Job On Yen Slurm?

The `scancel JOBID` command will cancel your job.  You can find the unique numeric `JOBID` of your job with `squeue`. You can also cancel all of your running and pending jobs with `scancel -u USERNAME` where `USERNAME` is your username.

### How Do I Constrain My Job To Specific Nodes?

Certain nodes may have particular features that your job requires, such
as a GPU. These features can be viewed as follows:

```{.yaml .no-copy title="Terminal Output"}
USER@yen1:~$ sinfo -o "%20N  %5c  %5m  %64f  %10G"
NODELIST              CPUS   MEMOR  AVAIL_FEATURES                                                    GRES
yen[10-16,20-22]      64+    10315  (null)                                                            (null)
yen-gpu1              64     25736  GPU_BRAND:NVIDIA,GPU_UARCH:AMPERE,GPU_MODEL:A30,GPU_MEMORY:24GiB  gpu:4(S:0-
yen-gpu[2-3]          64     25736  GPU_BRAND:NVIDIA,GPU_UARCH:AMPERE,GPU_MODEL:A40,GPU_MEMORY:48GiB  gpu:4(S:0-
yen-gpu4              256    77322  GPU_BRAND:NVIDIA,GPU_UARCH:HOPPER,GPU_MODEL:H200,GPU_MEMORY:141G  gpu:2(S:0-
```

For example, to ensure that your job will run on a node that has an NVIDIA H200 GPU, you can include the `-C`/`--constraint` option to the `sbatch` command or in an `sbatch` script. Here is a trivial example command that demonstrates this: 

```bash title="sbatch Command"
sbatch -C "GPU_MODEL:H200" -G 1 -p gpu --wrap "nvidia-smi"
```

At present, only GPU-specific features exist, but additional node features may be added over time.
