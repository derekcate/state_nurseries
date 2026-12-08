Frozen copies of the Phase 2 plant lists (Kansas, West Texas, Virginia,
checked 2026-12-07). Tests load these instead of `data/offerings/`, so a
monthly `catalog:fetch` that changes the real lists doesn't break the tests
(and `deploy.sh`). Change them only to test something new.
