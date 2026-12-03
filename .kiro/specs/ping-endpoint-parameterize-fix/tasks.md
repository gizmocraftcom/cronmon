# Implementation Plan

- [x] 1. Write bug condition exploration test
  - **Property 1: Bug Condition** - Array Data Ping Crashes With TypeError
  - **CRITICAL**: This test MUST FAIL on unfixed code - failure confirms the bug exists
  - **DO NOT attempt to fix the test or the code when it fails**
  - **NOTE**: This test encodes the expected behavior - it will validate the fix when it passes after implementation
  - **GOAL**: Surface counterexamples that demonstrate the bug exists
  - **Scoped PBT Approach**: Scope the property to concrete failing cases: a job with `is_logging = true` and array `data`
  - Add the feature test in `tests/Feature` using the existing PHPUnit database setup
  - Bug Condition (from design): `isBugCondition(input)` where the job exists AND `job.is_logging == true` AND `isArray(input.data)`
  - Test cases: `GET /ping/{uuid}?data[]=x`, `GET /ping/{uuid}?data[a]=x`, `POST /ping/{uuid}` with JSON `{"data": {"k": "v"}}`, JSON `{"data": []}`
  - Assert Expected Behavior: HTTP 200, no `TypeError`, and a stored ping whose `data` equals `json_encode(input.data)`
  - Run test on UNFIXED code
  - **EXPECTED OUTCOME**: Test FAILS (this is correct - it proves the bug exists)
  - Document counterexamples found (e.g. "`?data[]=x` returns 500 with `Grammar::parameterize(): Argument #1 ($values) must be of type array, int given`, zero rows in `pings`, `last_run` updated")
  - Mark task complete when test is written, run, and failure is documented
  - _Requirements: 1.1, 1.2, 2.1, 2.2_

- [x] 2. Write preservation property tests (BEFORE implementing fix)
  - **Property 2: Preservation** - Non-Array Data Behavior Unchanged
  - **IMPORTANT**: Follow observation-first methodology
  - Observe on UNFIXED code: ping with no `data` returns 200, updates `last_run`, stores a ping with null `data` when logging is enabled
  - Observe on UNFIXED code: `?data=hello` stores `hello` unchanged, and a JSON-looking string is not re-encoded
  - Observe on UNFIXED code: with `is_logging = false`, array and string `data` update `last_run` and create no ping
  - Observe on UNFIXED code: an unknown UUID returns the 404 JSON "Job not found" response
  - Write property-based tests (isBugCondition false) from the Preservation Requirements in design:
    - random strings and null: stored `data` equals the input
    - random combinations of `is_logging` and `data` type: ping count rises by 1 only when logging is enabled, and `last_run` always updates
    - unknown UUIDs: 404 JSON response
  - Include the direct `Cronjob::ping()` calls with no argument or a string, as in `tests/CronjobTest.php`
  - Run tests on UNFIXED code
  - **EXPECTED OUTCOME**: Tests PASS (this confirms baseline behavior to preserve)
  - Mark task complete when tests are written, run, and passing on unfixed code
  - _Requirements: 3.1, 3.2, 3.3, 3.4_

- [x] 3. Fix for array `data` crashing the ping endpoint

  - [x] 3.1 Implement the fix
    - In `app/Models/Cronjob.php`, in `ping($data = '')`, add `if (is_array($data)) { $data = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR); }` before building the `Ping`
    - Leave null and string values unchanged
    - Do not change `ApiController::ping`, the `last_run` handling, or the schema
    - _Bug_Condition: isBugCondition(input) where job.is_logging == true AND isArray(input.data)_
    - _Expected_Behavior: expectedBehavior(result) - HTTP 200, no TypeError, stored ping data == json_encode(input.data)_
    - _Preservation: Preservation Requirements from design - null, string, logging-disabled and unknown-UUID behavior unchanged_
    - _Requirements: 2.1, 2.2, 3.1, 3.2, 3.3, 3.4_

  - [x] 3.2 Verify bug condition exploration test now passes
    - **Property 1: Expected Behavior** - Array Data Is Logged As JSON
    - **IMPORTANT**: Re-run the SAME test from task 1 - do NOT write a new test
    - The test from task 1 encodes the expected behavior
    - When this test passes, it confirms the expected behavior is satisfied
    - **EXPECTED OUTCOME**: Test PASSES (confirms bug is fixed)
    - _Requirements: 2.1, 2.2_

  - [x] 3.3 Verify preservation tests still pass
    - **Property 2: Preservation** - Non-Array Data Behavior Unchanged
    - **IMPORTANT**: Re-run the SAME tests from task 2 - do NOT write new tests
    - **EXPECTED OUTCOME**: Tests PASS (confirms no regressions)
    - Confirm all tests still pass after fix (no regressions)
    - _Requirements: 3.1, 3.2, 3.3, 3.4_

- [x] 4. Checkpoint - Ensure all tests pass
  - Ensure all tests pass, including the existing `tests/CronjobTest.php` and `tests/BrowserKit/UiTest.php`, and ask the user if questions arise.
