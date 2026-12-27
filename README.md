# Scribe

A multi-tenant knowledge and agent API. Upload documents, ask questions, and get answers that cite the exact passages they rest on. The same knowledge is available to your code over REST and to AI agents over MCP, and nothing an agent wants to write is saved until a person approves it.

![A question has no answer, a person approves a note proposed by an agent, and the same question is then answered with a citation](docs/demo.gif)

Laravel 13, PHP 8.5, PostgreSQL 17 with pgvector, Redis with Horizon, the Laravel AI SDK, laravel/mcp, Passport and React.

## Run it

You need PHP 8.5 with the `pdo_pgsql` and `redis` extensions, Node 22 and Docker. No model provider key is needed.

```bash
docker compose up -d
composer setup
php artisan passport:keys
php artisan db:seed
composer dev
php artisan queue:work --queue=default,ingestion,agents,webhooks --timeout=0
```

Open http://localhost:8000 and log in as `demo@example.com` with the password `password`. Horizon needs a Unix system. On Windows use the `queue:work` command above.

To run the production image locally instead, with Horizon and the scheduler, use `docker compose --profile app up --build` after the steps above and stop `composer dev` first. The first build takes several minutes.

**Offline models.** `.env.example` sets `SCRIBE_OFFLINE_MODELS=true`. Embeddings, reranking and answers then come from small word-matching stand-ins in `app/Ai/Offline`. They quote sentences from your documents and do not write prose, so they show the pipeline, not the quality of a real model. For real answers set it to `false` and fill in `ANTHROPIC_API_KEY`, `OPENAI_API_KEY` and `COHERE_API_KEY`. Vectors from different embedding models cannot be mixed, so re-index your documents after switching.

## Use the API

Create a client on the **API clients** page, then:

```bash
TOKEN=$(curl -s localhost:8000/oauth/token \
  -d grant_type=client_credentials -d client_id=$ID -d client_secret=$SECRET \
  -d scope="documents:write answers:create" -d resource=http://localhost:8000/api/v1 | jq -r .access_token)

curl -H "Authorization: Bearer $TOKEN" -F file=@handbook.pdf localhost:8000/api/v1/documents

curl -N -H "Authorization: Bearer $TOKEN" -H "Accept: text/event-stream" -H "Content-Type: application/json" \
  -d '{"question": "How long do refunds take?"}' localhost:8000/api/v1/answers
```

| Endpoint                                    | Scope              | Purpose                           |
| ------------------------------------------- | ------------------ | --------------------------------- |
| `GET /documents`, `GET /documents/{id}`     | `documents:read`   | List and inspect documents        |
| `POST /documents`, `DELETE /documents/{id}` | `documents:write`  | Add a file or URL, delete         |
| `POST /documents/{id}/versions`             | `documents:write`  | Re-index as a new version         |
| `POST /search`                              | `knowledge:search` | Ranked passages                   |
| `POST /answers`                             | `answers:create`   | Cited answer, as JSON or a stream |
| `GET /tools`, `POST /tools/{name}/calls`    | per tool           | Tool calling without MCP          |
| `GET /tool-approvals/{id}`                  | none               | Outcome of your own write request |
| `POST /agent-runs`, `GET /agent-runs/{id}`  | `agents:run`       | Let the built-in agent do a task  |
| `GET /usage?month=YYYY-MM`                  | `usage:read`       | Tokens and cost                   |
| `/webhook-endpoints`                        | `webhooks:manage`  | Status notifications              |

All paths start with `/api/v1`. For MCP, point your client at `http://localhost:8000/mcp`; it finds the authorization server by itself.

## How it works

### Milestone 1: ingestion

Every document has numbered versions. A chain of queued jobs extracts text, splits it along headings, embeds the chunks and activates the version. Activation is one transaction, so a search sees the old version or the new one and never a half-indexed mix. Failed steps retry with backoff. When retries run out, the version is marked failed and a replay job waits on the `dead-letter` queue:

```bash
php artisan queue:work --queue=dead-letter --stop-when-empty
```

Webhooks report each status change. Check the `X-Scribe-Signature: t=...,v1=...` header, where `v1` is the HMAC-SHA256 of `{t}.{body}` with your endpoint's secret. Scanned PDFs are rejected, because there is no OCR.

### Milestone 2: search and answers

Vector search and full-text search each propose 40 chunks. Reciprocal rank fusion (`k = 60`, weights in `config/scribe.php`) merges them and a reranker orders the best 20. If the reranker is down, the fused order is used. The model sees only the top passages, and citations that point at no passage are removed. A near-identical question reuses the earlier answer until any of the tenant's documents change. Questions with different figures, such as 2024 and 2025, never share an answer.

### Milestone 3: agents and access

The MCP server and the REST tools run the same three tool classes: `search_knowledge`, `read_document` and `create_note`. A client sees only the tools its scopes allow, and each call checks the scope again. Tokens name their issuer and the resource they were issued for, so a REST token does not work on `/mcp`. Clients can identify themselves with a client metadata document or register dynamically. `create_note` always waits for a person in the dashboard, and no token can approve anything.

### Milestone 4: evaluation and safety

`php artisan scribe:eval` indexes the sets in `resources/evals`, one tenant each, and scores context precision, context recall, faithfulness and answer relevance. CI fails when a score drops below its threshold.

CI runs this gate with the offline models. That catches regressions in chunking, search, citations and refusals. **It does not measure a real model.** Add the three provider keys as repository secrets and the `live-evaluation` job repeats the gate with real models and a model as the judge, including a prompt-injection case the offline model cannot judge.

Against prompt injection, retrieved text is delimited and kept out of the instructions, the answering model has no tools, writes need a person, and replies are checked before they are returned: images and links that are not in the sources are removed, and a reply that leaks the instructions is withheld. None of this makes injection impossible.

Emails, phone numbers, payment cards, IBANs and US social security numbers are replaced before text goes to a model. Names and postal addresses are not detected.

### Milestone 5: operations

- **Budgets:** `monthly_token_budget` on a tenant stops model calls with status 402. Usage is known only after a call, so requests already running can overshoot it.
- **Cost:** each answer reports its tokens and cost. Models without a price in `config/scribe.php` are reported as unpriced, not as free. Monthly reports are stored on the first of each month and sent by webhook.
- **Failover:** if Claude is overloaded, the second provider answers. Five failures or very slow calls within a minute open a circuit breaker for 30 seconds. Embeddings have no fallback, because vectors from another model would not match.
- **Tracing:** each request is one OpenTelemetry trace, and each model call in it is a span with model, tokens and cost. Start the local viewer with `docker compose --profile observability up -d` (port 3030) and set `OTEL_PHP_AUTOLOAD_ENABLED=true`. This needs the `opentelemetry` PHP extension.

## Deploy

`terraform/` describes an AWS setup: web, worker and scheduler containers on ECS Fargate, RDS PostgreSQL, ElastiCache, S3 and a load balancer.

1. Build and push the image.
2. Set `domain`, `certificate_arn` and `image`, configure a state backend, and apply.
3. Fill in the secret named by the `app_secret_arn` output. Use `php artisan key:generate --show` and the two files that `php artisan passport:keys` creates.
4. Run the `migrate_command` output, then redeploy the services.

The Horizon dashboard shows jobs of every tenant. List the operators who may open it, separated by commas, in `HORIZON_VIEWERS`.

## Test

```bash
php artisan test --parallel
php artisan scribe:eval --details
composer ci:check
```
