# Scribe build plan (researched Dec 2026)

These two projects appear only on your DRAFT target resume. Each one moves to your main resume once its public GitHub repo exists and the features below actually work. Until then, the draft never goes to a company or a portal.

Timelines assume 10 to 12 hours a week alongside your full-time job. Every milestone ends with tests passing in CI and a short note in the README, so the repo shows steady, real progress.

## What changed since the last plan

- Laravel 13 (released March 2026, needs PHP 8.3 or newer) now ships a first-party AI SDK, native pgvector queries, JSON:API resources, queue routing and job attributes such as Tries, Backoff and Timeout. Both plans now use these instead of third-party packages.
- Laravel's official MCP package (laravel/mcp) supports OAuth 2.1 and Sanctum, and the MCP spec released on 28 July 2026 made servers stateless and tightened authorization. Scribe now targets that spec.
- OpenTelemetry auto-instrumentation for Laravel (open-telemetry/opentelemetry-auto-laravel 1.12, Dec 2026) supports Laravel 13, so tracing needs little hand-written code.
- The main Kafka package for Laravel (mateusjunges/laravel-kafka 3.0, Dec 2026) supports Laravel 13 and needs the rdkafka PHP extension.
- For high throughput, Laravel Octane with FrankenPHP is the usual default in 2026. Its main risk is state leaking between requests, so the plan includes a test for that.

---

## Project 2: Scribe, an AI knowledge and agent API (about 10 weeks)

**What it is:** an API that ingests a company's documents, answers questions with cited sources, and lets AI agents search and act on that knowledge through MCP. It is multi-tenant from day one.

**Stack**

- PHP 8.5, Laravel 13, Laravel AI SDK (agents, embeddings, reranking, failover, usage tracking, test fakes)
- PostgreSQL 17 with pgvector (HNSW index) and built-in full-text search
- Redis and Horizon for queues; Laravel 13 queue routing and job attributes
- laravel/mcp for the MCP server, with OAuth 2.1 through Passport
- Claude as the main model, with a second provider as failover; any embeddings provider the AI SDK supports
- OpenTelemetry, Pest, Docker, Terraform, GitHub Actions

**Ingestion**

- Upload a file or import a URL. A chain of queued jobs then extracts text (PDF, HTML, Markdown), splits it along headings, creates embeddings and stores them.
- Documents are versioned. Re-indexing builds a new version and switches over in one step, so search never sees half-indexed data.
- Jobs retry with backoff, failures go to a dead-letter queue, and status updates go out by webhook.

**Retrieval and answers**

- Hybrid search: pgvector similarity and full-text search each return about 40 candidates. They are merged with reciprocal rank fusion (k = 60, adjustable weights) and then reranked through the AI SDK.
- The answer endpoint uses only the retrieved chunks, cites the exact chunks it used and streams the reply to the client.
- A semantic cache reuses answers to near-identical questions until the source documents change. Prompt caching cuts the cost of repeated instructions.

**Agents and security**

- The MCP server offers search, read-document and create-note tools, built to the 2026-07-28 spec (stateless, with issuer checks on tokens). A matching REST tool-calling API serves clients that don't use MCP.
- Each tenant gets OAuth clients, and each tool has its own permission scope. Writing tools use the AI SDK's human-approval flow.
- Prompt-injection defences: retrieved text is kept apart from instructions, every tool call is checked against its scope, and outputs are checked before they are returned.
- Personal data is redacted before text is sent to a model.

**AI operations**

- An evaluation set per test tenant measures the four standard metrics: context precision, context recall, faithfulness and answer relevance. CI fails if a score drops below its threshold.
- Per-tenant token budgets and cost per request come from the SDK's usage data, with a monthly usage report per tenant.
- Provider failover and a circuit breaker for when a model is slow or down.
- Every model call is traced with token counts, latency and cost.

**Milestones**

1. Weeks 1-2: tenants, upload, ingestion jobs, chunking, embeddings, versioning. What it proves: solid queue and pipeline design.
2. Weeks 3-4: hybrid search, rank fusion, reranking, cited answers, streaming. What it proves: retrieval done properly, not just a chatbot wrapper.
3. Weeks 5-6: MCP server, OAuth 2.1, tool scopes, human approval for write tools. What it proves: agent-ready APIs built to the latest spec.
4. Weeks 7-8: evaluation set and CI gate, injection defences, redaction. What it proves: you treat AI quality and safety like tests.
5. Weeks 9-10: budgets, failover, circuit breaker, tracing, Terraform deploy, README with a demo GIF. What it proves: production AI operations and cost control.

---

## When a project is done

1. Push it to a public GitHub repo with a clear README, passing CI and a short demo.
2. Tell Claude. The project then moves to your main resume with its GitHub link, and the "Planned" label comes off.

## Sources read (Dec 2026)

- Laravel 13 release notes (laravel.com)
- Laravel AI SDK documentation (laravel.com)
- Laravel MCP documentation (laravel.com)
- MCP 2026-07-28 specification announcement (blog.modelcontextprotocol.io)
- open-telemetry/opentelemetry-auto-laravel and mateusjunges/laravel-kafka (packagist.org)
- AWS Prescriptive Guidance on row-level security for multi-tenant PostgreSQL
- Neon guide to hybrid search with reciprocal rank fusion
- Atlan overview of RAG evaluation metrics and tools
- Laravel Octane in 2026, FrankenPHP vs Swoole vs RoadRunner (dev.to)
