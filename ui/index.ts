// Public barrel for the school-ai-planner UI — reachable from any surface as
// `@school-ai-planner` once `hkm ui sync` has federated it.
//
// The PAGES are deliberately not exported: the teacher surface globs its own
// `teacher/Pages/**/*.tsx` and resolves them by component key, so an export here
// would be a second way to reach the same component and the two would drift.
// Types are what another surface can reuse. There is no JSON client: every page
// here is a read, and the pages hold no write path.
export * from "./teacher/lib/types";
