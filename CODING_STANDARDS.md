# Coding standards

Read before writing code and again at review time by the standards reviewer, on top of `CLAUDE.md` and `CONTEXT.md`. It is an index, not a second rulebook: a rule with an owner is listed here as the consequence a reviewer checks, with a pointer to the owner, and the rule's own text stays there. Written out in full are the code-comment rule and the judgment checks that no harness can run and that have no other public home.

## Text style

Owned outside this repo by the maintainer and copied here verbatim, so edit no line of the list. Check each against the diff.

- Prose in a changed file is one paragraph per line, as are GitHub issue and PR bodies and comments. Table rows and list items keep one line each, and code blocks stay as written. Commit messages, code comments, and docblocks stay wrapped, in the file's existing style or else the language's usual one.
- All prose (docs, comments, commit messages), and every new or renamed identifier, uses American English.
- A list of three or more uses the Oxford comma, in "and" and "or" lists alike.
- New or changed user-facing prose (README, docs, admin help text, and CHANGELOG copy) does not use the em dash as sentence punctuation. "No choice" dropdown options framed like "— Select —" (WordPress style) are allowed. Code comments, commit bodies, and PR bodies are exempt.
- "&" appears only in Title Case or ALL CAPS text; sentence case writes "and".
- These rules apply to text being written or edited anyway; untouched lines are not rewritten for style unless asked.

In this repo, user-facing prose also covers tag and option descriptions, picker help text, and `readme.txt`.

## Rules owned elsewhere

Check each against the diff. The owner decides what the rule says.

| What the reviewer checks | Owner |
|---|---|
| A comment, PHPDoc, doc, or CHANGELOG line about a GB plugin (free or Pro) states the consequence for us, never how the plugin does it. | `CLAUDE.md` §Documentation ownership, the co-resident row |
| Code written in an unreleased cycle says `@since Unreleased`. | `CLAUDE.md` §Documentation ownership, the "Shipped versions" row |
| `## [Unreleased]` in `CHANGELOG.md` is the difference from the last release, not a work log. | `CLAUDE.md` §Documentation ownership, the "Shipped versions" row |
| Every cited id carries its marker: `FW-n`, `#n`, or `<feature-slug>/NN`. A bare integer is a defect. | `docs/agents/issue-tracker.md` §IDs never appear bare |
| Shipped code, `docs/adr/`, `README.md`, and `CHANGELOG.md` never cite a `.scratch/` or `.claude/` path. | `docs/cross-link-rules.md` |
| A doc and the code that disagree are surfaced for a human decision. The diff does not quietly pick a side. | `CLAUDE.md` §Documentation ownership, the drift rule |
| A doc, PHPDoc, or comment may state a rule's consequence. Only the enforcing site names the rule's axis. | `docs/doc-rules.md`, the axis rule |
| A sentence about what an instrument does rests on a run or on an assertion, not on the code's shape or its own output. | `docs/doc-rules.md`, the instrument-claim rule |

## Code comments

**A comment states the CURRENT rule and its reason, once, as short as it stays true.** Keep every invariant, every "never X, because Y" guard, and anything a doc points at (a "see `fn()`'s PHPDoc" citation makes that docblock load-bearing). Cut what only explains how the code got here — what it replaced, what a draft did, which release fixed what — because `git log -S` finds it; the budget test in `CLAUDE.md` §This file's own budget applies (would the sentence be true had the instance never happened?). Cite FW/ADR/`#N` ids only where they point to live work or a decision, never as provenance. An id may close a `@since` line or label a test that guards against a regression, as a lookup key after one clause of what changed; the story behind it stays in the commit and the CHANGELOG. One reason gets stated once; other sites point to it.

**A comment that states a rule another site owns may MOVE to the owner** (the axis rule in `docs/doc-rules.md`), leaving a pointer — relocation, never duplication. Trim only a comment the diff already touches; whole-file passes only when asked, verified by an unchanged `php -w` strip plus the file's harnesses.

## Judgment checks no harness runs

### A change to a shared helper is checked at every function that uses it

Follow a changed helper, code set, or constant into each function that reads it, not only the call site the issue names. A caller the change reaches by a path the issue never mentions is where the regression shows up. (#213: adding `U`, `c`, and `r` to the time codes reached `remove_time` and `remove_date`.)

### A change to how an input is read is checked on every way the input can arrive

Name each route an input takes to the changed code and check them all: the field's return format, a custom Format the author sets, and a separate field joined in. The same split applies to other tag families, so look for the equivalent routes there. (#213: a custom Format `U` is a different route from a field return format `U`.)

### A claim about runtime behavior rests on a measurement or an assertion

Each sentence the diff adds about what the code does at runtime (in the CHANGELOG, a doc, a PHPDoc, or a test matrix) traces to a run in the change's own record or to a harness assertion. A consequence that only follows from reading the code is flagged: say it was not measured, measure it, or drop it. This widens the instrument-claim rule above to every runtime claim. (#198: a CHANGELOG line about `the_date()` and a sentence calling §CT6 a check of globals it never reads were both inferred.) The same holds in a conversation: a fact a question or a scope decision rests on, when it describes what the code does at runtime, is measured before the question is asked, and is marked "measured" or "not yet measured". (#213: an ISO value reaching the fallback list was said to lose its time, which widened the issue's scope; one harness case disproved it after the decision was taken.)

### A new pin names the revert that turns it red

Each new assertion in a harness or a testbed `verify.php` arm says which revert of the change makes it fail, and the change's record shows that revert run. A pin that no revert of our code fails measures the dependency, and its comment says so rather than claiming our code. (#151: the P3b tainted-host arm passed with the fix removed, because GB blanks the `{{content}}` tag before our render runs, while its comment said it pinned our frame.)

### A case a test leaves out names the code that makes it unreachable

A generator, alphabet, or case list that leaves a shape out says why the shape cannot occur, and names the product code that keeps it out. "The editor never does X" is a claim about the product, so check that no render path or control treats X as valid. A shape the product handles on purpose is generated, not assumed away. (#211: the removal generator left out an empty slot A because "the editor never stores a gap", while `bws_fold_slot_struct()` renders an empty `try_` slot A as an attempt.)

### An acceptance criterion is a behavior measured against the previous build

A criterion that names rendered output or preserved behavior is met by running concrete wire through the previous build and this one, not by confirming the mechanism the criterion describes. Check the criterion this way:

- Assert the structure, never a scalar reduced from it. A test that reads one field of a chain or list cannot see a change to its shape.
- Write out what the old wire could spell before treating a green legacy corpus as coverage. Flat tag wire could hold two source steps, and the second could only be a taxonomy, so the shape space is small enough to list.
- Build a harness's input through the real normalizer, never as a literal. A key a rebuilding normalizer drops is absent everywhere, and only a test that goes through it can see that.
- Pair every "this is not shown" check with a positive control that fails when the sentinel string moves, and run the pair against the unfixed code first.
- Output that moved is a defect when the equivalent, already-correct construct, such as a slot against the same wire on a base tag, gives a different answer.

To measure: `git checkout <base> -- includes/`, render both sides, and compare. (#104: four defects shipped on wire the editor authored directly while the suite stayed green, including a `{{join}}` slot that vanished behind a term hop. 1.18.0: `foldConfig()` in `slot-fold-control.js` dropped `takesFirstUsable`, so two CHANGELOG claims were false while a harness that built its config as a literal passed. The record of the first is `docs/design-history/multi-step-slot-sources.md`.)

### A `require` or `include` of a path in `.distignore` is `file_exists`-guarded

A path `.distignore` lists is present in the dev checkout and absent from the released ZIP, so an unguarded `require` of it works locally and fatals for every user. The guard carries a comment saying `.distignore` strips the path. Dev-only code reachable from a shipped hook gets the same scrutiny as the hook. To sweep: `grep -rnE "'[^']*(tools|docs|deprecated-files)/" --include=*.php includes bws-gb-dynamic-tags-extensions.php autoload.php` lists every single-quoted path under those roots in shipped PHP, comments included. It finds the path even when the `require` sits on a later line, as `$cli_cmd` does in `bws-gb-dynamic-tags-extensions.php`. Each hit that reaches a `require` or `include`, directly or through a variable, needs its guard. A double-quoted path, or any other `.distignore` root, needs its own pattern.

### A change to the upgrade pass is exercised from an older stored version

`bws_dynamic_tags_rebuild_allowlist_on_upgrade()` runs only when `bws_dynamic_tags_installed_version` differs from the code's version. A testbed running the working copy already stores the dev version, so the pass is skipped, and a change to `TagConverter::rebuild_allowlist()` or `PatternCache::reconcile_site( 'upgrade' )` looks untouched or passing. Clear the stored version, or set it to a stale value, before the run, as `tools/fixtures/core-structures/verify-upgrade-lock.php` does at UL1 and UL3, and reason about a site upgrading from a released version. A diff that adds work to the pass without a run from an older version is flagged.

### Fixture data is plausible

Names, generations, and roles in a fixture read as real. A suffix fits the name it follows, and a surname is a surname, not a role. Implausible data shows up in editor screenshots and on testbed pages, and fixing an anchor fixture after matrix rows reference it ripples through their expected values. A fix keeps the test coverage: move the case to another fixture and do not drop it. Common US surnames are Smith, Johnson, Williams, Brown, Jones, and Davis.

### A visible fixture row's label states what it expects

A visible testbed row (`bws_fixture_gb_row` in `tools/fixtures/core-structures/blocks.php`) carries its matrix id and also what is expected, so the page reads on sight without a lookup in the matrix. The expected output when it is short (`J19 → Sales, Support`), the property under test otherwise (`TB2: header-less`). The matrix file keeps the full detail. That a row is visible at all is `docs/testbed.md` §MANDATORY when adding matrix rows.

### A hand-vendored library lives in `libs/`

A library dropped in by hand, such as Plugin Update Checker, goes in `libs/<lib>/`, never `vendor/`, which means Composer-managed and is stripped wholesale by a `.distignore` entry if the plugin ever uses Composer. It is runtime-required, so it is never listed in `.distignore`.

### A default is described as stripped at registration or recovered on read

There is no internal "bare default value". "Bare" describes only the author-facing tag string when an option is absent, never a stored or read state. A default is either stripped at registration or non-serialized, and the read recovers the canonical value. Prose and review comments say that, not "resolves its bare default", which wrongly implies an absent option carries a value. The mechanism is in `docs/tag-reference.md` §Default serialization strategy.

## Judgment checks owned elsewhere

Each is one line here. The owner holds the rule.

- A composing tag threads the editor-injected `id` into every post-based sub-read. Owner: `CONTEXT.md` I11.
- A new `use:` value qualifies on uniqueness or on a cross-source analog, and is rejected only when both fail. Owner: `CONTEXT.md` I4.
- A public `bws_register_*()` function is defined at plugin top-level load, not in the deferred registration pass, because a site snippet registering on `init` runs before that pass. Owner: `CONTEXT.md` §Registration-API load order.

## Do not flag

A reviewer has flagged each of these wrongly. A new entry needs the same history, one line, and its owner.

- A shipped file under a `tools/triggers/map.json` entry's `files`: only a changed line naming one of the entry's `symbols` fires it there, while `wholeFiles` fire on any edit, and `trigger-map-test.js` fails when a symbol occurs in none of the `files` (#151: dropping `content-helpers.php` failed it, though a `wholeFiles` file held the symbol). Owner: `tools/triggers/match.js` header.
- An issue id closing a `@since` line, such as `@since Unreleased Reads post content in batches (#188).` It is a lookup key after one clause of what changed. Owner: this file, §Code comments.
