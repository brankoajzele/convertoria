# Convertoria

Convertoria is a small example Symfony API for submitting long-running file conversion jobs.

The API accepts `CSV`, `JSON`, `XLSX`, and `ODS` uploads, persists a conversion job, dispatches async work to RabbitMQ through Symfony Messenger, and lets the client poll status and download the converted output later. The worker still simulates a long-running task, but it now parses the uploaded customer records and writes real normalized `JSON` or `XML` output.

1. `POST /api/v1/conversion-jobs` stores the upload, persists a `queued` job, and immediately returns `202 Accepted`.
2. Symfony Messenger sends `ProcessConversionJobMessage` to RabbitMQ.
3. A separate worker consumes the queue, marks the job `processing`, parses the uploaded file, writes the converted output file, and marks the job `completed` or `failed`.

## Tech Stack

- PHP 8.5
- Symfony 8.0
- Symfony Messenger with RabbitMQ transport
- Doctrine ORM + Doctrine Migrations
- PostgreSQL 16
- Nginx + PHP-FPM
- Docker Compose
- PHPUnit

## Architecture Summary

Key pieces:

- `src/Controller/ConversionJobController.php`, thin REST controller for submit/status/list/download endpoints.
- `src/Service/JobSubmissionService.php`, persists the job and dispatches the async message.
- `src/Message/ProcessConversionJobMessage.php`, queue payload carrying the job id.
- `src/MessageHandler/ProcessConversionJobMessageHandler.php`, worker-side orchestration and status transitions.
- `src/Storage/FileStorageInterface.php` + `src/Storage/LocalFileStorage.php`, storage abstraction backed by a mounted local volume.
- `src/Converter/FileConversionServiceInterface.php` + `src/Converter/FileConversionService.php`, format-aware converter that sleeps, parses supported input files, and writes normalized JSON/XML output.
- `src/Entity/ConversionJob.php`, domain entity with enum-backed formats/status and lifecycle timestamps.

## Job Lifecycle

Supported statuses:

- `queued`
- `processing`
- `completed`
- `failed`

Timestamps are persisted as the worker moves the job through its lifecycle, and failures retain the error message for later inspection.

## Local Setup

Preferred workflow:

```bash
make bootstrap-env
```

```bash
make up
```

In another terminal, run the migration:

```bash
make migrate
```

The worker service is part of the compose stack and starts automatically.
`make up` starts the stack in detached mode; use `make logs` to follow output.

Useful lifecycle commands:

```bash
make down
```

```bash
make logs
```

```bash
make worker
```

Ports to keep in mind:

- API: `http://localhost:8080`
- RabbitMQ AMQP: `5672`
- RabbitMQ management UI: `http://localhost:15672`

Default RabbitMQ credentials:

- user: `guest`
- password: `guest`

## Example API Usage

Submit a job:

```bash
curl -X POST http://localhost:8080/api/v1/conversion-jobs \
  -F "file=@./fixtures/customers/small/customers.csv" \
  -F "outputFormat=json"
```

Example response:

```json
{
  "id": "0195b1aa-8d58-7a24-a1c6-6fcb8f9d353e",
  "status": "queued",
  "statusUrl": "/api/v1/conversion-jobs/0195b1aa-8d58-7a24-a1c6-6fcb8f9d353e",
  "downloadUrl": "/api/v1/conversion-jobs/0195b1aa-8d58-7a24-a1c6-6fcb8f9d353e/download"
}
```

Check job status:

```bash
curl http://localhost:8080/api/v1/conversion-jobs/0195b1aa-8d58-7a24-a1c6-6fcb8f9d353e
```

List recent jobs:

```bash
curl http://localhost:8080/api/v1/conversion-jobs
```

Download the converted file:

```bash
curl -L \
  http://localhost:8080/api/v1/conversion-jobs/0195b1aa-8d58-7a24-a1c6-6fcb8f9d353e/download \
  -o converted.json
```

Generate the static customer fixture sets used for demos and manual testing:

```bash
make fixtures-generate
```

This writes sample customer list datasets under `fixtures/customers/{small,medium,large}` in four formats:
`csv`, `json`, `xlsx`, and `ods`.

Fixture path pattern:

```text
./fixtures/customers/<size>/customers.<format>
```

Available sizes:

- `small`
- `medium`
- `large`

Available input formats:

- `csv`
- `json`
- `xlsx`
- `ods`

Included dataset sizes:

- `small`: 1,000 customers
- `medium`: 10,000 customers
- `large`: 100,000 customers

Columns in dataset:

- `entity_id`
- `firstname`
- `lastname`
- `email`
- `default_billing_street_1`
- `default_billing_street_2`
- `default_billing_city`
- `default_billing_postcode`
- `default_billing_country_id`
- `is_active`

## Main Endpoints

- `POST /api/v1/conversion-jobs`
```bash
curl -X POST http://localhost:8080/api/v1/conversion-jobs \
  -F "file=@./fixtures/customers/small/customers.csv" \
  -F "outputFormat=json"
```

Note, for larger fixtures such as `medium` and `large`, the upload request is still immediate from the API perspective, but the file transfer itself will naturally take longer than the `small` examples.

- `GET /api/v1/conversion-jobs`
```bash
curl http://localhost:8080/api/v1/conversion-jobs
```

- `GET /api/v1/conversion-jobs/{id}`
```bash
JOB_ID="replace-with-job-id"
curl http://localhost:8080/api/v1/conversion-jobs/${JOB_ID}
```

- `GET /api/v1/conversion-jobs/{id}/download`
```bash
JOB_ID="replace-with-job-id"
curl -L \
  http://localhost:8080/api/v1/conversion-jobs/${JOB_ID}/download \
  -o converted.json
```

## Design Decisions

- `202 Accepted` on submission, the job is persisted and queued, not completed inline.
- RabbitMQ + Messenger, keeps HTTP ingestion and long-running work decoupled.
- Local storage abstraction, makes the storage backend replaceable later with S3 or another object store.
- Safe stored filenames, storage paths are generated from the job id rather than trusting the client filename.
- Failure persistence, worker exceptions are converted into a durable `failed` state with an error message.

## Testing

Run the full PHPUnit test suite:

```bash
make test
```

Run PSR-12 checks against `src/`:

```bash
make cs
```

Auto-fix PHPCS-fixable issues in `src/`:

```bash
make cs-fix
```
