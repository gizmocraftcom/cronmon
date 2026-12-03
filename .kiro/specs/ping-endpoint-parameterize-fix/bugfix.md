# Bugfix Requirements Document

## Introduction

A request to the ping endpoint (`/ping/{uuid}`, `ApiController::ping`) fails with a 500 error: `Illuminate\Database\Grammar::parameterize(): Argument #1 ($values) must be of type array, int given`. The ping handler passes `request('data')` unchecked to `Cronjob::ping()`, which saves it as the `data` attribute of a new `Ping` for jobs with logging enabled. When the request supplies `data` as an array (for example `?data[]=x`, `?data[a]=x`, or a form or JSON body with a nested `data` value), the insert's first attribute is an array. Laravel's `compileInsert` then treats the insert as a batch insert and fails on the next attribute, the integer `cronjob_id`. The error is raised after `last_run` is saved, and the ping is not logged.

The bug was reproduced locally on job id 12 (`f57e26e1-167a-4ca6-bf70-57a6b7a2947b`, `is_logging = 1`). A plain GET returns 200, and `?data[]=x` returns 500 with the reported exception.

## Bug Analysis

### Current Behavior (Defect)

1.1 WHEN a ping request is made to a job with logging enabled and the `data` parameter is an array (e.g. `?data[]=x` or `?data[a]=x`) THEN the system throws a `TypeError` from `Grammar::parameterize()` and returns HTTP 500

1.2 WHEN the `data` parameter is an array THEN the system fails to record the ping log entry, even though `last_run` has already been updated

### Expected Behavior (Correct)

2.1 WHEN a ping request is made to a job with logging enabled and the `data` parameter is an array THEN the system SHALL respond successfully (no HTTP 500) and SHALL NOT throw a `TypeError`

2.2 WHEN the `data` parameter is an array THEN the system SHALL store a ping log entry whose `data` is a string representation of the array (JSON-encoded)

### Unchanged Behavior (Regression Prevention)

3.1 WHEN a ping request has no `data` parameter THEN the system SHALL CONTINUE TO update `last_run`, return HTTP 200, and (if logging is enabled) store a ping with null `data`

3.2 WHEN a ping request has a scalar string `data` parameter and logging is enabled THEN the system SHALL CONTINUE TO store that string unchanged in the ping's `data`

3.3 WHEN the job has logging disabled THEN the system SHALL CONTINUE TO update `last_run` and not create a ping record, regardless of the `data` value

3.4 WHEN the UUID does not match any job THEN the system SHALL CONTINUE TO return the 404 JSON "Job not found" response
