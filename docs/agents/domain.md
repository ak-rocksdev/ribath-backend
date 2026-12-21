# Domain docs

Ribath's shared domain vocabulary lives in this backend repository:

- Read `CONTEXT.md` for the domain terms relevant to the task.
- Read relevant decisions in `docs/adr/` before changing that domain.
- Use the existing terminology in specs, issues, tests and UI. Surface conflicts with an ADR rather than silently overriding it.
- Known drift: `CONTEXT.md` describes one Kelas per Jadwal Mengajar; ADR 0006 allows multiple Kelas. Follow ADR 0006 until the glossary is corrected.
- The frontend repo uses these same domain references; keep cross-repo links current when changing them.

Do not rename `CONTEXT.md` or create a duplicate glossary as part of setup.
