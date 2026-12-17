# Forward live fixes to master

When an emergency fix merges into `live`, [Forward-port live fixes](../.github/workflows/forward-port-live.yml) opens or links the corresponding PR into `master`. This lets you start with one PR and bring the same patch into both branches ahead of the next release. Releases and PRs labeled `live-only` are skipped. A new forward-port starts at `master` on `forward-port/live-<PR number>` and contains the patch that landed on `live`. Its description links to the source as `Forward-port of #<PR number>.` Auto-merge uses **Create a merge commit** and waits for the required approval and status checks on `master`.

## Set up the workflow

1. Merge the workflow into `master`, the repository's default branch. The `pull_request_target` event loads the workflow from that branch and filters for PRs targeting `live`. [GitHub event reference](https://docs.github.com/en/actions/reference/workflows-and-actions/events-that-trigger-workflows#pull_request_target)
2. In the repository's **Settings → Actions → Policies**, add or update an active workflow execution policy scoped to `.github/workflows/forward-port-live.yml`. Under **Restrict events**, allow `pull_request_target`. If an organization or enterprise policy blocks the event, ask its owner to update the inherited policy. Check **Policy insights** for blocked runs. [GitHub Actions policy setup](https://docs.github.com/en/actions/how-tos/administer/control-workflow-execution#creating-a-workflow-execution-policy)
3. Register a GitHub App and install it on this repository with **Contents** and **Pull requests** set to **Read and write**. Keep the App out of the branch ruleset bypass lists. Under **Settings → Secrets and variables → Actions**, add the App's client ID as the repository variable `FORWARD_PORT_APP_CLIENT_ID` and its private key as the repository secret `FORWARD_PORT_APP_PRIVATE_KEY`. The installation token lets CI start when the App opens the PR. [App token setup](https://github.com/actions/create-github-app-token#usage) · [GitHub token behavior](https://docs.github.com/en/actions/concepts/security/github_token#when-github_token-triggers-workflow-runs)
4. Ensure the repository allows auto-merge and `master` allows merge commits. The workflow uses a GitHub-hosted runner and checks out the workflow revision. It uses Git objects to read and apply the source patch.
5. Create the `live-only` repository label for changes that should stay on `live`.
6. Before enabling the workflow for emergency fixes, the PR author coordinates an end-to-end run with the installed App and verifies the generated PR, required checks and merge-commit auto-merge.

## Use it

- Use a `release/` source branch or apply the `release` label before merging a release PR. The workflow skips it.
- Apply `live-only` before merging a fix meant only for `live`. If a forward-port is already open, close it on GitHub to cancel its pending merge.
- When you already have a counterpart, put `Master PR: #1234`, `Master version: <full PR URL>`, or `Live twin of #1234 (master)` on its own line in the live PR description. The workflow also recognizes `twin of #1234`, `backport of #1234` and `port of #1234` in the title. It checks the counterpart targets `master` and verifies the patch before adding the backlink. The counterpart keeps its existing merge settings.
- New forward-port PRs list other open forward-ports under **Other pending emergency fixes**. To include a manually created PR in this list, apply the `emergency-fix-to-master` label. The workflow skips numbers already linked in the description.
- Add verification for the `master` version in the new PR. The description links to the source verification and carries over standalone GitHub attachment links for screen recordings. Add a recording if the fix changes the UI and the original PR did not have one.

## Recover a failed run

When forwarding fails, the App comments on the live PR, mentions its author and links to the Actions run. If the patch conflicts, the landed range cannot be verified, or the fix changes an Actions workflow, create the forward-port manually from `master` and link to the live PR. An already-applied patch can finish without a new PR.

After correcting a policy, credential, or transient GitHub error, rerun the failed job. The workflow can resume from its own branch or open PR. If a maintainer modifies the generated branch, closes the PR, or converts it to a draft, review the PR manually. Auto-merge is enabled only when the workflow creates the PR. A rerun preserves the PR’s current setting. If the first attempt to enable auto-merge fails, check the PR’s status and enable **Create a merge commit** auto-merge there once the issue is resolved.
