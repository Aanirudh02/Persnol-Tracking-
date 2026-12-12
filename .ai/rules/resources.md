---
paths:
  - 'resources/**'
---

# Resources

## Stale public/hot makes every page unstyled
A Vite dev server that crashes or is killed leaves public/hot behind (git-ignored). Laravel then loads all CSS/JS from that dead address: pages render unstyled (giant SVG logo on /login) while page tests still pass. Delete public/hot to use public/build, or run `npm run dev`. tests/Feature/FrontendAssetsTest.php fails when this happens; run it after frontend changes.
