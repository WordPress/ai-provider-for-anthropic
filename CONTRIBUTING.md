# Contributing Guidelines

Welcome to the AI Provider for Anthropic plugin!  Here you'll find information on how to get started contributing to the plugin.

## Merging PRs

All members of the [ai-provider-for-anthropic-maintainers team](https://github.com/orgs/WordPress/teams/ai-provider-for-anthropic-maintainers) within the WordPress org on GitHub have the ability to review and merge PRs.  If you are not a maintainer but have reviewed a PR and are confident in the code, approve the PR and comment pinging @wordpress/ai-provider-for-anthropic-maintainers or a specific maintainer who has been involved in the PR.  Once a maintainer confirms there are no objections, you are free to merge the PR into `trunk`.

Most PRs will be automatically assigned a release milestone, but please make sure your merged PR was assigned one.  Doing so creates the historical legacy of what code landed when, and makes it possible for all project contributors (even non-technical ones) to access this information.

## Joining the ai-providers-for-anthropic-maintainers team

If you have 2-3 meaningful accepted contributions, ask in the [#core-ai Slack channel](https://wordpress.slack.com/archives/C08TJ8BPULS) to get added to a specific section of the CODEOWNERS file so you're auto-assigned for PR reviews.

If you have 3-5 meaningful PR reviews after being added to CODEOWNERS, ask in the [#core-ai Slack channel](https://wordpress.slack.com/archives/C08TJ8BPULS) to get added to the ai-provider-for-anthropic-maintainers team.

## Closing PRs

Sometimes, a PR may not be mergeable, no matter how much additional effort is applied to it (e.g. out of scope).  In these cases, it’s best to communicate with the contributor graciously while describing why the PR was closed, this encourages productive future involvement.

Make sure to:

1. Thank the contributor for their time and effort.
2. Fully explain the reasoning behind the decision to close the PR.
3. Link to as much supporting documentation as possible.

If you’d like a template to follow:

> Thanks \_\_\_\_ for the time you’ve spent on this PR.
>
> I’m closing this PR because \_\_\_\_. To clarify further, \_\_\_\_.
>
> For more details, please see \_\_\_\_ and \_\_\_\_.

## Releasing

The following can be copied into a [new, blank GitHub issue](https://github.com/WordPress/ai-provider-for-anthropic/issues) whose title is formatted as `Release version X.Y.Z`.  Once the issue is submitted, the checklist in the body of the issue should be followed to release a new version of the Abilities package.  All references to `X.Y.Z` below should be updated to the actual release version number.

```
This issue is for tracking changes for the X.Y.Z release.  Target release date: **DD Month YYYY.**

## Pre-release steps

- [ ] Review and merge/punt #

## [Release steps](https://github.com/WordPress/ai-provider-for-anthropic/blob/trunk/CONTRIBUTING.md#releasing)

- [ ] Branch: Starting from `trunk`, cut a release branch named `release/X.Y.Z` for your changes.
- [ ] Version bump: Bump the version number in `plugin.php` and `readme.txt` if it does not already reflect the version being released.
- [ ] Update `@since`: Find all new `@since n.e.x.t` and `@since x.x.x` lines and update those with the new version number in place of `n.e.x.t` and `x.x.x`.
- [ ] Changelog: Add/update the changelog in `CHANGELOG.md` and in `readme.txt`.
- [ ] Props: update `CREDITS.md` file with any new contributors, confirm maintainers are accurate.
- [ ] Readme updates: Make any other readme changes as necessary in `README.md` and `readme.txt`.
- [ ] New files: Check to be sure any new files/paths that are unnecessary in the production version are included in `.gitattributes`.
- [ ] Merge release PR: Make a non-fast-forward merge from your release branch to `trunk` (or merge the pull request).
- [ ] Push: Push your trunk branch to GitHub (e.g. `git push origin trunk`).
- [ ] [Wait for build](https://xkcd.com/303/): Head to the [Actions](https://github.com/WordPress/ai-provider-for-anthropic/actions) tab in the repo and wait for it to finish if it hasn't already.  If it doesn't succeed, figure out why and start over.
- [ ] Check the build: Check out the `trunk` branch and test for functionality locally.
- [ ] Test: Check the [tests](https://github.com/WordPress/ai-provider-for-anthropic/actions/workflows/phpunit.yml) are passing.  Only proceed if everything tests successfully.
- [ ] Release: Create a [new release](https://github.com/WordPress/ai-provider-for-anthropic/releases/new), naming the tag and the release with the new version number, and targeting the `trunk` branch.  Paste the changelog for the release from [`CHANGELOG.md`](https://github.com/WordPress/ai-provider-for-anthropic/blob/trunk/CHANGELOG.md) into the body of the release and include a link to `[View all items closed in the milestone](https://github.com/WordPress/ai-provider-for-anthropic/milestone/#?closed=1)`.  The release should now appear under [releases](https://github.com/WordPress/ai-provider-for-anthropic/releases).

## Post-release steps

- [ ] Close milestone: Edit the [milestone](https://github.com/WordPress/ai-provider-for-anthropic/milestone/#) with release date (in the `Due date (optional)` field) and link to GitHub release (in the `Description field`), then close the milestone.
- [ ] Punt incomplete items: If any open issues or PRs which were milestoned for `X.Y.Z` do not make it into the release, update their milestone to `X.Y+1.0` or `Future Release`.
- [ ] Profile badges: Grant new contributors the `Core AI Contributor` [profile badge](https://make.wordpress.org/ai/wp-admin/tools.php?page=profile-badges).
- [ ] Update handbook: Update the [AI handbook](https://make.wordpress.org/ai/handbook/projects/) with the latest from the plugin, including the plugin overview and features (from `README.md` and `readme.txt`), the upcoming version milestone links, and links to the new release.
```
