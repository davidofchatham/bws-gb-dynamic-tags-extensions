# Issue tracker: hybrid — local specs, GitHub bugs

Two homes, split by ONE question: **must the record outlive the change?**

| Work | Home | Why |
|---|---|---|
| Bugs; anything someone outside waits on; a defect CLASS on its second instance | GitHub Issues (`gh` CLI) | Durable, externally visible. Already `CLAUDE.md` §Spec lifecycle's rule. |
| A spec (PRD) for one in-flight piece of work | `.scratch/<feature-slug>/spec.md` | Rewritable in place; readable during a GitHub outage; lifted into `docs/design-history/` at merge |
| The build tickets it breaks into | `.scratch/<feature-slug>/issues/<NN>-<slug>.md` | Numbered per feature from `01`, so they never collide with `#N` |
| PUBLICATION of in-flight work | the pull request body | One durable public record, at the moment it is reviewable |
| Enhancements, open questions | a `.scratch/plans/` home **plus** a `docs/future-work.md` item | Nobody outside waits on them; the committed tracker item keeps them visible |

`.scratch/` is gitignored. A file there reaches the repo only by the lift below, never in place. Two
things live there and they are not the same shape: `.scratch/<feature-slug>/` is one piece of in-flight
work and is dispositioned at merge (§When the work merges), while `.scratch/plans/` holds long-lived design plans that can outlast many features (with
`.scratch/plans/archive/` for finished ones). A plan is not a feature slug.

## Why this is not the retired `SPEC.md`

`CLAUDE.md` §Spec lifecycle retired a root `SPEC.md` and forbids creating one. This is not that.
`SPEC.md` was ONE file for ALL work, unbounded, with no death date. A `.scratch/<feature-slug>/`
directory has a named scope and a defined end at merge. Scope and an end are what `SPEC.md` lacked.

## When the work merges

This section owns the rule; every other doc points here. A finished `.scratch/<feature-slug>/` directory gets a disposition per file, by what the file is:

| File | Disposition |
|---|---|
| Spec, or a plan | **Lift** into `docs/design-history/` (the default). The file moves and no copy stays behind. Sanitize as part of the lift, before the commit that publishes it: client names, hostnames, row IDs and local paths. A partial lift leaves the remainder and says it is an extract |
| A spec not worth committing (a thin slice fully carried by the homes `docs/spec-lifecycle.md`'s post-ship migration lists, plus the CHANGELOG and the commit body) | **Archive** to `.scratch/archive/` |
| Tickets and other working files that might be worth referencing later | **Archive** to `.scratch/archive/`. Tickets are not committed, unless a ticket is the only record of a design decision, in which case lift that decision |
| Throwaway output (a sweep log, a scratch dump) | **Delete** |

- **The PR body is the second record, not a substitute.** It holds the review conversation and what changed under challenge, which a lifted spec does not. Where there is a PR, write both.
- **Never lift an unbuilt plan.** `docs/design-history/` is never corrected, so an unshipped intention filed there is indistinguishable from a shipped decision.
- **A lifted file is frozen, except that an incorrect identifier is repaired in place** (a renamed version, a wrong SHA, a dead issue number, a moved path). A stale claim is not: a design the code has since moved past was true when written.
- **Before deleting anything, settle where its parts land**, defaulting to a lift. Deleting is not the default for a spec.
- Cite a lifted file with a provenance verb, per `CLAUDE.md` §Documentation ownership.

## The local half

- One feature per directory: `.scratch/<feature-slug>/`
- Spec at `.scratch/<feature-slug>/spec.md`
- Tickets one file each at `issues/<NN>-<slug>.md`, `01` up, dependency order — never one combined file
- Triage state is a `Status:` line near the top (role strings in `triage-labels.md`)
- Blocking is a `Blocked by: NN, NN` line near the top
- Conversation appends under a `## Comments` heading
- **Cite a local ticket as `<feature-slug>/NN`, never a bare integer** — see the ID rule below

## The GitHub half

- Create: `gh issue create --title "..." --body "..."` (heredoc for multi-line)
- Read: `gh issue view <number> --json title,state,labels,body,comments --jq '.title, .state, ([.labels[].name] | join(", ")), .body, (.comments[] | "--- " + .author.login + ": " + .body)'`. Not `--comments`: when gh does not write to a terminal, that flag prints the comments only, so an issue with none prints nothing (measured 2026-12-08).
- List: `gh issue list --state open --json number,title,body,labels,comments --jq '[.[] | {number, title, body, labels: [.labels[].name], comments: [.comments[].body]}]'`
- Comment: `gh issue comment <number> --body "..."`
- Label: `gh issue edit <number> --add-label "..."` / `--remove-label "..."`
- Close: `gh issue close <number> --comment "..."`
- Repo is inferred from `git remote -v`.

## IDs never appear bare

Three sequences coexist. Every citation carries its marker, always:

- `FW-84` — a `docs/future-work.md` tracker row
- `#84` — a GitHub issue
- `<feature-slug>/03` — a local ticket

A bare integer is ambiguous between all three. `FW-71` and `#71` are different things.

## When a skill says "publish to the issue tracker"

- A **spec** → write `.scratch/<feature-slug>/spec.md`.
- **Build tickets** → write one file each under `.scratch/<feature-slug>/issues/`.
- A **bug**, or anything whose record must outlive the change → `gh issue create`.
- Unsure → ask. Do not default to GitHub.

**Text that will be POSTED is not hard-wrapped.** GitHub renders issue comments, issue bodies, PR
bodies and review comments with GFM's line-break extension, where a single newline becomes a `<br>`.
A paragraph wrapped at 100 columns therefore renders with a break every 100 characters, mid-sentence,
and the damage is worse on a narrow screen than on the desktop width it was wrapped for. One
paragraph, one line; blank lines separate blocks; tables and list items keep their own lines.

This is the same shape as the house Markdown convention (`CODING_STANDARDS.md` §Text style) and lands here
because the consequence is different: elsewhere hard wrap costs readability and diff churn, and on a
posted surface it is visible breakage in the rendered text.

## When a skill says "fetch the relevant ticket"

A path → read the file. A bare `#42` → the Read command in §The GitHub half.

## Wayfinding operations

Used by `/wayfinder`. The **map** is a file with one **child** per ticket. Local only —
wayfinding never runs against GitHub Issues here.

- **Map**: `.scratch/<effort>/map.md` — Notes / Decisions-so-far / Fog.
- **Child**: `.scratch/<effort>/issues/NN-<slug>.md`, from `01`, question in the body. `Type:`
  records `research`/`prototype`/`grilling`/`task`; `Status:` records `claimed`/`resolved`.
- **Blocking**: `Blocked by: NN, NN`. Unblocked when every listed file is `resolved`.
- **Frontier**: open, unblocked, unclaimed; lowest number wins.
- **Claim**: set `Status: claimed` and save before any work.
- **Resolve**: append the answer under `## Answer`, set `Status: resolved`, then append a
  context pointer to Decisions-so-far in `map.md`.
