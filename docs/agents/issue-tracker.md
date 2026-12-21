# Issue tracker: GitHub

This repository uses [GitHub Issues](https://github.com/ak-rocksdev/ribath-backend/issues) for tracked work. Use `gh` and explicitly target `ak-rocksdev/ribath-backend`.

- List: `gh issue list --repo ak-rocksdev/ribath-backend`.
- Read: `gh issue view <number> --repo ak-rocksdev/ribath-backend --json number,title,body,state,labels,comments,url`.
- Create: `gh issue create --repo ak-rocksdev/ribath-backend --title "..." --body "..."`.
- Label: `gh issue edit <number> --repo ak-rocksdev/ribath-backend --add-label ready-for-agent`.
- Use `ready-for-agent` only after the user has approved the spec and plan for implementation; a discussion or open documentation PR is not approval.
- Link the related issue URL in `ak-rocksdev/ribath-masjid-hub` when work spans both repositories; do not assume their issue numbers match.
- Before creating an issue, check for duplicates and confirm the target repo. Pull requests are not an issue-triage surface.

Existing project documents remain references; tracker setup does not remove or migrate them.
