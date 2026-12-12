---
paths:
  - 'tests/**'
---

# Tests

## Tests only ever run on in-memory SQLite
tests/TestCase.php::createApplication() throws before RefreshDatabase if the default connection is not sqlite :memory: (cached config or a shell DB_URL/DB_CONNECTION would otherwise wipe local MySQL or production Supabase). phpunit.xml DB_* env vars use force="true". Never point tests at a real database or weaken this guard; covered by tests/Unit/SafeTestDatabaseTest.php.
