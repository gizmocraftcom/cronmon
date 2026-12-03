# Ping Endpoint Parameterize Fix Bugfix Design

## Overview

A ping request to `/ping/{uuid}` (GET or POST) returns HTTP 500 when the `data` input is an array and the job has `is_logging` enabled. `ApiController::ping` passes `request('data', null)` straight to `Cronjob::ping()`, which builds `new Ping(['data' => $data])`. With an array as the first attribute, Laravel's `Builder::insert()` treats the insert as a batch insert. It then fails with `Grammar::parameterize(): Argument #1 ($values) must be of type array, int given` when it reaches the integer `cronjob_id`. `last_run` has already been saved by then, so the ping is recorded as a run but not logged.

The fix normalizes `$data` inside `Cronjob::ping()` before it reaches the `Ping` model. Arrays are JSON-encoded, and null and strings pass through unchanged. Placing the change in the model method covers every caller, not just the controller.

## Glossary

- **Bug_Condition (C)**: A ping is made to a job with `is_logging` enabled and `data` is an array.
- **Property (P)**: The request succeeds and a ping row is stored whose `data` is the JSON encoding of the array.
- **Preservation**: Behavior for null data, string data, logging-disabled jobs, and unknown UUIDs, which must not change.
- **ApiController::ping**: Handler in `app/Http/Controllers/ApiController.php` for `ping.get` and `ping.post`. It looks up the job and calls `$job->ping(request('data', null))`.
- **Cronjob::ping**: Method in `app/Models/Cronjob.php` that updates `last_run` and, when `is_logging` is set, saves `new Ping(['data' => $data])`.
- **Ping.data**: A nullable `text` column on `pings` (migration `2016_12_08_085236_add_data_field_to_pings.php`).
- **is_logging**: Boolean on the job that enables ping logging.

## Bug Details

### Bug Condition

The bug manifests when a job with logging enabled receives a ping whose `data` input is an array (query string `data[]=x` or `data[a]=x`, or a form or JSON body with a nested `data`). `Cronjob::ping()` does not check the type of `$data` before assigning it to a text column attribute. Eloquent then hands an array-valued attribute to the query builder, which misreads the insert as a batch insert.

**Formal Specification:**
```
FUNCTION isBugCondition(input)
  INPUT: input of type PingRequest (uuid, method, data)
  OUTPUT: boolean

  job := findByUuid(input.uuid)
  RETURN job EXISTS
         AND job.is_logging == true
         AND isArray(input.data)
END FUNCTION
```

**Expected behavior:**
```
FUNCTION expectedBehavior(result)
  INPUT: result of type PingOutcome (httpStatus, job, storedPing)
  OUTPUT: boolean

  RETURN result.httpStatus == 200
         AND no TypeError raised
         AND result.storedPing EXISTS
         AND result.storedPing.data == json_encode(input.data)
END FUNCTION
```

### Examples

- `GET /ping/{uuid}?data[]=x` on a logging job: currently 500 with the `TypeError`. Expected 200 and a ping with `data = '["x"]'`.
- `GET /ping/{uuid}?data[a]=x` on a logging job: currently 500. Expected 200 and a ping with `data = '{"a":"x"}'`.
- `POST /ping/{uuid}` with JSON body `{"data": {"status": "ok", "n": 3}}` on a logging job: currently 500. Expected 200 and a ping with `data = '{"status":"ok","n":3}'`.
- `GET /ping/{uuid}?data[]=x` on a job with logging disabled: no insert is attempted and the request already succeeds. This must stay unchanged.
- Edge case, empty array (JSON body `{"data": []}`): expected 200 and a ping with `data = '[]'`.
- Edge case, nested arrays and non-ASCII values: JSON encoding must not fail or drop the entry (for example `data[a][b]=é`).

## Expected Behavior

### Preservation Requirements

**Unchanged Behaviors:**
- A ping with no `data` still updates `last_run`, returns 200, and stores a ping with null `data` when logging is enabled.
- A scalar string `data` is stored unchanged.
- A job with logging disabled still updates `last_run` and creates no ping, whatever `data` holds.
- An unknown UUID still returns the 404 JSON "Job not found" response.

**Scope:**
All inputs where `data` is not an array are unaffected by this fix. This includes:
- Requests with no `data` parameter.
- Requests with a string `data` parameter.
- Pings to jobs with logging disabled.
- Direct calls to `Cronjob::ping()` with no argument or a string, as in `tests/CronjobTest.php` and `tests/BrowserKit/UiTest.php`.
- Lookups of unknown UUIDs.

## Hypothesized Root Cause

1. **Missing input type normalization (most likely)**: `request('data')` can return an array, and neither `ApiController::ping` nor `Cronjob::ping` converts it before building the `Ping`.
   - `Ping` has no `$casts` entry or mutator for `data`.
   - The column is `text`, so only scalar values are valid.

2. **Eloquent/Builder batch-insert heuristic**: `Builder::insert()` treats the insert as a batch when the first value of the attributes array is an array. `compileInsert` then calls `parameterize()` on each value, and the integer `cronjob_id` fails the `array` type hint. This explains the error text. It is a symptom of cause 1 and not a separate defect.

3. **Controller trusts raw request input**: the controller does no validation of `data`. This allows the array in, but rejecting the request would contradict requirement 2.1, so it is not the chosen fix.

The reproduction in the bugfix document (job id 12: plain GET returns 200, `?data[]=x` returns 500) matches this analysis. It only needs confirmation by the exploratory test.

## Correctness Properties

Property 1: Bug Condition - Array data is logged as JSON instead of crashing

_For any_ ping request where the bug condition holds (isBugCondition returns true), the fixed `Cronjob::ping` and `ApiController::ping` SHALL complete without raising a `TypeError`, respond with HTTP 200, and store a ping whose `data` equals the JSON encoding of the supplied array.

**Validates: Requirements 2.1, 2.2**

Property 2: Preservation - Non-array data behavior is unchanged

_For any_ ping request where the bug condition does NOT hold (isBugCondition returns false), the fixed code SHALL produce the same result as the original code. Null data is stored as null and string data is stored unchanged. No ping is created for jobs with logging disabled. `last_run` is updated. Unknown UUIDs return the 404 JSON response.

**Validates: Requirements 3.1, 3.2, 3.3, 3.4**

## Fix Implementation

### Changes Required

Assuming our root cause analysis is correct:

**File**: `app/Models/Cronjob.php`

**Function**: `ping($data = '')`

**Specific Changes**:
1. **Normalize array data**: before building the `Ping`, convert array input to a string.
   - `if (is_array($data)) { $data = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR); }`
   - `JSON_PARTIAL_OUTPUT_ON_ERROR` keeps `json_encode` from returning `false` on bad input, such as invalid UTF-8 in a query string.
   - Do the conversion inside the `is_logging` branch, or before it with no side effects. Either way `last_run` handling does not change.
2. **Leave other types alone**: null and strings pass through unchanged, which keeps requirements 3.1 and 3.2.
3. **No controller change**: `ApiController::ping` keeps passing `request('data', null)`. The model method is the single entry point to `Ping` creation, so the fix applies to all callers.
4. **No schema change**: `pings.data` is already a nullable `text` column.

## Testing Strategy

### Validation Approach

The testing strategy follows a two-phase approach: first, surface counterexamples that demonstrate the bug on unfixed code, then verify the fix works correctly and preserves existing behavior. Tests go in `tests/Feature` (PHPUnit, using the existing database setup) and `tests/CronjobTest.php`.

### Exploratory Bug Condition Checking

**Goal**: Surface counterexamples that demonstrate the bug BEFORE implementing the fix. Confirm or refute the root cause analysis. If we refute, we will need to re-hypothesize.

**Test Plan**: Write feature tests that create a job with `is_logging = true`, send ping requests with array `data`, and assert HTTP 200 and a stored ping. Run these on the UNFIXED code to observe the failures.

**Test Cases**:
1. **List Array Test**: `GET /ping/{uuid}?data[]=x` (will fail on unfixed code with the `TypeError`)
2. **Associative Array Test**: `GET /ping/{uuid}?data[a]=x` (will fail on unfixed code)
3. **JSON Body Test**: `POST /ping/{uuid}` with JSON `{"data": {"k": "v"}}` (will fail on unfixed code)
4. **Empty Array Test**: JSON body `{"data": []}` (may fail on unfixed code; an empty array may take a different path in the builder)

**Expected Counterexamples**:
- HTTP 500 with `Grammar::parameterize(): Argument #1 ($values) must be of type array, int given`, and zero rows in `pings` although `last_run` changed.
- Possible causes: missing normalization of `data` (primary), batch-insert detection on the first attribute (mechanism), or an unexpected second source of arrays in the request (would refute the hypothesis).

### Fix Checking

**Goal**: Verify that for all inputs where the bug condition holds, the fixed function produces the expected behavior.

**Pseudocode:**
```
FOR ALL input WHERE isBugCondition(input) DO
  result := ping_fixed(input)
  ASSERT expectedBehavior(result)
END FOR
```

### Preservation Checking

**Goal**: Verify that for all inputs where the bug condition does NOT hold, the fixed function produces the same result as the original function.

**Pseudocode:**
```
FOR ALL input WHERE NOT isBugCondition(input) DO
  ASSERT ping_original(input) = ping_fixed(input)
END FOR
```

**Testing Approach**: Property-based testing is recommended for preservation checking because:
- It generates many test cases automatically across the input domain.
- It catches edge cases that manual unit tests might miss.
- It provides strong guarantees that behavior is unchanged for all non-buggy inputs.

**Test Plan**: Observe behavior on UNFIXED code first for null, string, logging-disabled and unknown-UUID inputs, then write tests capturing that behavior.

**Test Cases**:
1. **No Data Preservation**: A ping without `data` returns 200, updates `last_run`, and stores a ping with null `data`. Confirm on unfixed code, then after the fix.
2. **String Data Preservation**: `?data=hello` stores `hello` unchanged, including strings that look like JSON (they must not be re-encoded).
3. **Logging Disabled Preservation**: With `is_logging = false`, array and string `data` update `last_run` and create no ping.
4. **Unknown UUID Preservation**: An unknown UUID returns the 404 JSON "Job not found" body.

### Unit Tests

- `Cronjob::ping(['x'])`, `ping(['a' => 'x'])`, `ping([])` and a nested array store the matching JSON string.
- `Cronjob::ping()` and `ping(null)` store null or empty data as before. `ping('text')` stores `text`.
- Array input with invalid UTF-8 does not raise and still creates a ping.
- `ping()` with logging disabled creates no ping.

### Property-Based Tests

- Generate random arrays (nested, mixed keys and values, unicode) and assert no exception and `json_decode($ping->data, true)` equals the input, for the cases where the encoding is lossless.
- Generate random strings and null and assert the stored `data` equals the input, as before the fix.
- Generate random combinations of `is_logging` and `data` type and assert the ping count increases by 1 only when logging is enabled, and `last_run` always updates.

### Integration Tests

- Full HTTP flow through `ping.get` and `ping.post` for each array shape, asserting status 200 and the stored ping.
- After an array ping, the job show page (the recent pings view) renders the stored JSON string without error.
- A sequence of array, string, and no-data pings on the same job logs each as expected.
