"""Forward a merged live PR using Git objects and the GitHub API."""

import json
import os
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory


def git(*args, input=None, env=None, check=True, quiet=False):
    return subprocess.run(
        ["git", *args], input=input, env=env, check=check,
        cwd=env.get("GIT_WORK_TREE") if env else None,
        stdout=subprocess.PIPE, stderr=subprocess.PIPE if quiet else None,
    )


def api(path, *, method="GET", data=None, paginate=False):
    args = ["gh", "api", "--method", method, path]
    if paginate:
        args += ["--paginate", "--slurp"]
    if data is not None:
        args += ["--input", "-"]
    result = subprocess.run(
        args, input=json.dumps(data) if data is not None else None,
        stdout=subprocess.PIPE, text=True, check=True,
    )
    return json.loads(result.stdout)


def rev(ref):
    return git("rev-parse", "--verify", ref).stdout.decode().strip()


def diff(base, head):
    return git(
        "-c", "core.quotePath=true", "diff", "--binary", "--full-index",
        "--no-renames", "--no-ext-diff", "--no-textconv", base, head, "--",
    ).stdout


def apply_to(base, patch, index_env, *, reverse=False, check_only=False, quiet=True):
    git("read-tree", base, env=index_env)
    if patch:
        args = ["apply", "--cached", "--whitespace=nowarn"]
        args += ["--check"] if check_only else ["--3way"]
        if reverse:
            args.append("--reverse")
        # Git can materialize files during a three-way apply. Keep them outside
        # the trusted checkout and discard them after each attempt.
        with TemporaryDirectory() as worktree:
            apply_env = {**index_env, "GIT_WORK_TREE": worktree}
            applied = git(*args, input=patch, env=apply_env, check=False, quiet=quiet)
        if applied.returncode:
            return None
    return git("write-tree", env=index_env).stdout.decode().strip()


def fast_forward_patch(source, landing, pull):
    commits = {
        commit["sha"].encode()
        for page in api(f"{pull}/commits?per_page=100", paginate=True)
        for commit in page
    }
    if len(commits) == source["commits"] and landing.encode() in commits:
        # Find where the PR's first-parent history meets the previous live
        # history, then verify every commit in the range belongs to the PR.
        history = git("rev-list", "--first-parent", "-n", str(len(commits) + 1), landing)
        base = next((sha.decode() for sha in history.stdout.splitlines() if sha not in commits), None)
        if base and set(git("rev-list", f"{base}..{landing}").stdout.splitlines()) == commits:
            return diff(base, landing)
    raise RuntimeError("Could not verify the full fast-forward range landed on live.")


def landed_patch(source, landing, index_env, pull):
    head = rev("refs/forward-port/source")
    if head != source["head"]["sha"]:
        raise RuntimeError("The live PR head changed after merge.")
    if head == landing:
        return fast_forward_patch(source, landing, pull)

    parents = git("show", "-s", "--format=%P", landing).stdout.decode().split()
    if len(parents) > 1:
        return diff(parents[0], landing)

    # Rebase can land several commits. Reconstruct the expected tree from the
    # source head for each possible parent instead of assuming a commit count.
    landing_tree = rev(f"{landing}^{{tree}}")
    for distance in range(1, source["commits"] + 1):
        parent = rev(f"{landing}~{distance}")
        base = git("merge-base", parent, head).stdout.decode().strip()
        patch = diff(base, head)
        if (
            patch
            and apply_to(parent, patch, index_env) == landing_tree
            and apply_to(landing, patch, index_env, reverse=True) == rev(f"{parent}^{{tree}}")
        ):
            return diff(parent, landing)
    raise RuntimeError("Could not verify the range of commits landed on live.")


def referenced_master_pr(source, repo):
    body = source["body"] or ""
    reference = rf"(?:#|https://github\.com/{re.escape(repo)}/pull/)([1-9][0-9]*)"
    lines = re.findall(rf"^Master (?:PR|version):[ \t]*{reference}\b", body, re.I | re.M)
    counterpart = rf"(?:twin|backport|port) of {reference}\b"
    title_twins = re.findall(rf"\b{counterpart}", source["title"], re.I)
    body_twins = re.findall(rf"^(?:Live )?{counterpart}(?: \(master\))?\.?[ \t]*\r?$", body, re.I | re.M)
    numbers = set(lines + title_twins + body_twins)
    if len(numbers) > 1:
        raise RuntimeError("Multiple master counterparts are named. Check the source PR.")
    return numbers.pop() if numbers else None


def related_links(open_prs, repo, body, current):
    related = []
    for pr in open_prs:
        if pr["number"] == current:
            continue
        managed = (
            pr["head"]["repo"]
            and pr["head"]["repo"]["full_name"] == repo
            and re.fullmatch(r"forward-port/live-[1-9][0-9]*", pr["head"]["ref"])
        )
        if managed or any(label["name"] == "emergency-fix-to-master" for label in pr["labels"]):
            number = pr["number"]
            if not re.search(rf"(?:#|https://github\.com/{re.escape(repo)}/pull/){number}\b", body):
                related.append(f"- #{number}")
    return "\n\n### Other pending emergency fixes\n\n" + "\n".join(related) if related else ""


def enable_auto_merge(pr):
    query = """
    mutation($id: ID!, $head: GitObjectID!) {
      enablePullRequestAutoMerge(input: {
        pullRequestId: $id, expectedHeadOid: $head, mergeMethod: MERGE
      }) { pullRequest { autoMergeRequest { mergeMethod } } }
    }
    """
    variables = {"id": pr["node_id"], "head": pr["head"]["sha"]}
    api("graphql", method="POST", data={"query": query, "variables": variables})


def notify_source_author(repo, number, source):
    path = f"repos/{repo}/issues/{number}/comments"
    marker = "<!-- saldi-forward-port-manual -->"
    comments = api(f"{path}?per_page=100", paginate=True)
    if any(
        marker in (comment.get("body") or "") and (comment.get("user") or {}).get("type") == "Bot"
        for page in comments
        for comment in page
    ):
        return
    author = (source.get("user") or {}).get("login", "")
    mention = f"@{author}, " if re.fullmatch(r"[a-zA-Z0-9-]+", author) else ""
    run = os.environ.get("GITHUB_RUN_ID", "")
    actions = f"https://github.com/{repo}/actions"
    if run.isdecimal():
        actions += f"/runs/{run}"
    body = (
        f"{marker}\n{mention}the automatic forward-port needs attention. "
        f"See the [Actions log]({actions}) to decide whether to rerun the job or finish the "
        "forward-port manually. Link the corresponding `master` PR here if you finish it manually."
    )
    api(path, method="POST", data={"body": body})


def main(index_env):
    event = json.loads(Path(os.environ["GITHUB_EVENT_PATH"]).read_text())
    repo = os.environ["GITHUB_REPOSITORY"]
    number = int(event["number"])
    pulls = f"repos/{repo}/pulls"
    pull = f"{pulls}/{number}"
    source = api(pull)
    if not source["merged"] or source["base"]["ref"] != "live":
        return
    if source["head"]["ref"].startswith("release/") or any(
        label["name"].casefold() in {"release", "live-only"} for label in source["labels"]
    ):
        print(f"Skipping live PR #{number} because it is a release or marked live-only.")
        return

    try:
        forward_source(index_env, repo, number, pulls, pull, source)
    except (RuntimeError, subprocess.CalledProcessError):
        try:
            notify_source_author(repo, number, source)
        except subprocess.CalledProcessError:
            print(f"Could not notify the author of live PR #{number}.")
        raise


def forward_source(index_env, repo, number, pulls, pull, source):
    landing = source["merge_commit_sha"]
    if not re.fullmatch(r"[a-f0-9]{40}", landing):
        raise RuntimeError("The live PR has no valid landing commit.")
    branch = f"forward-port/live-{number}"
    owner = repo.split("/")[0]
    existing = api(f"{pulls}?state=all&head={owner}:{branch}&base=master")
    if any(pr["state"] == "closed" for pr in existing):
        print(f"A previous forward-port for #{number} was closed. See its disposition.")
        return
    counterpart = referenced_master_pr(source, repo)
    open_prs = [
        pr for page in api(f"{pulls}?state=open&base=master&per_page=100", paginate=True)
        for pr in page
    ]

    git(
        "fetch", "--no-tags", "origin",
        "+refs/heads/master:refs/remotes/origin/master",
        "+refs/heads/live:refs/remotes/origin/live",
        f"+refs/pull/{number}/head:refs/forward-port/source",
    )
    live_history = git("rev-list", "--first-parent", "origin/live").stdout.splitlines()
    if landing.encode() not in live_history:
        raise RuntimeError("The landing commit is no longer on the first-parent live history.")
    patch = landed_patch(source, landing, index_env, pull)
    if not patch:
        print(f"Live PR #{number} landed without a patch.")
        return

    backlink = f"Forward-port of #{number}."
    if counterpart and not existing:
        target = api(f"{pulls}/{counterpart}")
        if target["base"]["ref"] != "master" or not (target["state"] == "open" or target["merged"]):
            raise RuntimeError("The linked counterpart must be open or merged into master.")
        git("fetch", "--no-tags", "origin", f"+refs/pull/{counterpart}/head:refs/forward-port/twin")
        twin_head = rev("refs/forward-port/twin")
        twin_base = git("merge-base", "origin/master", twin_head).stdout.decode().strip()
        if target["merged"]:
            # The merged head may now be an ancestor of master. Compare against
            # the recorded base of the counterpart instead of current master.
            twin_base = git("merge-base", target["base"]["sha"], twin_head).stdout.decode().strip()
            if twin_base == twin_head:
                if apply_to("origin/master", patch, index_env, reverse=True, check_only=True):
                    print(f"The patch from #{number} is already in master via #{counterpart}.")
                    return
                raise RuntimeError("Could not verify the patch in the merged counterpart.")
        if twin_head != target["head"]["sha"] or apply_to(twin_base, patch, index_env) != rev(
            f"{twin_head}^{{tree}}"
        ):
            raise RuntimeError("The linked master PR differs from the patch landed on live.")
        body = target["body"] or ""
        updated = body if backlink in body else f"{body.rstrip()}\n\n{backlink}"
        updated += related_links(open_prs, repo, updated, target["number"])
        if updated != body:
            api(f"{pulls}/{counterpart}", method="PATCH", data={"body": updated.strip()})
        print(f"Linked live #{number} to master #{counterpart}.")
        return

    master = rev("origin/master")
    if not existing and apply_to(master, patch, index_env, reverse=True, check_only=True):
        print(f"The patch from #{number} is already in master.")
        return

    # Recover a branch left by a partial run without overwriting it.
    remote = git("ls-remote", "--heads", "origin", f"refs/heads/{branch}").stdout
    parent = master
    old_head = None
    if existing and not remote:
        raise RuntimeError("The existing forward-port PR has no source branch.")
    if remote:
        git("fetch", "--no-tags", "origin", f"refs/heads/{branch}")
        old_head = rev("FETCH_HEAD")
        parent = rev(f"{old_head}^")
        git("merge-base", "--is-ancestor", parent, master)

    tree = apply_to(parent, patch, index_env, quiet=False)
    if tree is None:
        raise RuntimeError("The live patch conflicts with master. Forward-port it manually.")
    if tree == rev(f"{parent}^{{tree}}"):
        print(f"The patch from #{number} is already in master.")
        return
    if git("diff", "--quiet", parent, tree, "--", ".github/workflows").returncode:
        raise RuntimeError("Workflow changes require a manual forward-port.")

    stamp = git("show", "-s", "--format=%cI", landing).stdout.decode().strip()
    identity = {
        "GIT_AUTHOR_NAME": "Saldi forward-port",
        "GIT_AUTHOR_EMAIL": "saldi-forward-port@users.noreply.github.com",
        "GIT_AUTHOR_DATE": stamp,
        "GIT_COMMITTER_NAME": "Saldi forward-port",
        "GIT_COMMITTER_EMAIL": "saldi-forward-port@users.noreply.github.com",
        "GIT_COMMITTER_DATE": stamp,
    }
    head = git(
        "-c", "commit.gpgsign=false", "commit-tree", tree, "-p", parent,
        "-m", f"Forward-port live PR #{number}\n\nLanded-on-live: {landing}",
        env={**os.environ, **identity},
    ).stdout.decode().strip()
    if old_head and old_head != head:
        raise RuntimeError("The forward-port branch was changed. Review it manually.")
    if existing:
        pr = existing[0]
        if (
            pr["head"]["repo"]["full_name"] != repo
            or pr["head"]["sha"] != head
            or pr["draft"]
            or backlink not in (pr["body"] or "")
        ):
            raise RuntimeError("The existing forward-port PR was changed. Review it manually.")
    else:
        if not old_head:
            ref = f"refs/heads/{branch}"
            git("push", f"--force-with-lease={ref}:", "origin", f"{head}:{ref}")
        body = f"""## What are the changes about?

{backlink} This PR applies the patch from live commit `{landing}` to `master`.

## How I verified this

The workflow applied the verified live patch to `master` and built a commit from the resulting tree.
See #{number} for the original verification. Review and required checks run on this PR.
"""
        recordings = re.findall(
            r"(?m)^\s*(https://github\.com/user-attachments/assets/[0-9a-f-]{20,})\s*$",
            source["body"] or "",
        )
        if recordings:
            body += "\n## Screen recording\n\nFrom the live PR\n\n" + "\n".join(recordings)
        body += related_links(open_prs, repo, body, None)
        pr = api(pulls, method="POST", data={
            "title": f"Forward-port #{number}: {source['title']}"[:256],
            "head": branch, "base": "master", "body": body,
        })
        if pr["head"]["sha"] != head:
            raise RuntimeError("The forward-port branch changed while opening the PR.")

    print(f"Forward-port PR #{pr['number']} targets master.", flush=True)
    if not existing:
        enable_auto_merge(pr)


if __name__ == "__main__":
    with TemporaryDirectory() as temporary:
        git_dir = git("rev-parse", "--absolute-git-dir").stdout.decode().strip()
        main({
            **os.environ,
            "GIT_DIR": git_dir,
            "GIT_INDEX_FILE": str(Path(temporary) / "index"),
        })
