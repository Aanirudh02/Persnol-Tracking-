---
paths:
  - 'resources/**'
---

# Resources

## Stale public/hot makes every page unstyled
A Vite dev server that crashes or is killed leaves public/hot behind (git-ignored). Laravel would then load all CSS/JS from that dead address: every page unstyled (giant SVG icons) while page tests still pass. `AppServiceProvider::ignoreStaleViteHotFile()` handles it: outside production, if nothing listens at the hot address, pages use public/build. Keep that guard. Without the dev server, CSS/JS changes show only after `npm run build`. tests/Feature/FrontendAssetsTest.php covers this; run it after frontend changes.
