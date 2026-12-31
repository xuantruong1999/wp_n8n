# WordPress Automation — MVP Implementation Plan v2

**Ngày cập nhật:** 29/12/2026  
**Project root dự kiến:** `C:\Users\TruongNguyen\Sources\mvp`  
**Trạng thái:** Kế hoạch triển khai, chưa có implementation hay kết quả test thực tế.

## 1. Quyết định kiến trúc

- Một monorepo và Docker Compose dùng chung cho hai MVP.
- MySQL 8.4 LTS duy nhất, 5 database và 5 application users riêng. Không dùng MariaDB, SQLite, XAMPP hoặc n8n trong MVP. Ưu tiên tối thiểu service, chạy CLI one-shot theo nhu cầu.
- MVP 01: MainWP Free + PHP custom extension; không fork hoặc sửa Core/Child.
- MVP 02: Python 3.12 + Trafilatura + lxml thay cho .NET, AngleSharp và SmartReader. Python chỉ dành cho recovery service; PHP là lựa chọn native cho MainWP.
- WordPress PHP 8.3 Apache; GeneratePress Free và Gutenberg cho các site đích.
- Không cần AI, React, AWS, Redis, message broker, microservices hoặc CI/CD deployment trong MVP.
- Chỉ crawl và tái xuất bản nội dung có quyền sử dụng; mặc định tạo draft, không clone giao diện nguồn.

```mermaid
flowchart TD
    A[Administrator] --> P[Nginx local proxy]
    P --> M[MainWP Dashboard + PHP Extension]
    P --> S1[WordPress 01 + Child]
    P --> S2[WordPress 02 + Child]
    P --> S3[WordPress 03 + Child]
    M --> S1 & S2 & S3
    W[Python Wayback CLI/Worker] --> IA[Wayback CDX and snapshots]
    W --> P
    M --> D[(MySQL 8.4)]
    S1 & S2 & S3 --> D
    W --> D
```

7 services định nghĩa trong Compose: nginx, mysql, mainwp, wordpress01, wordpress02, wordpress03, wayback. Wayback chạy one-shot theo nhu cầu, không cần 7 container luôn hoạt động. Dùng network aliases cho proxy để browser và containers truy cập nhất quán hostname. Local HTTP chỉ dùng credential test; nếu MainWP yêu cầu HTTPS/private-host validation, test và cấu hình local TLS với CA tin cậy trước khi tiếp tục, không bỏ xác thực TLS hoặc SSRF protection.

## 2. Project structure

```text
mvp/
├── README.md
├── docker-compose.yml
├── .env.example
├── .gitignore
├── docs/
│   └── MVP-Implementation-Plan-v2.md
├── infrastructure/
│   ├── mysql/init/
│   ├── nginx/nginx.conf
│   └── wordpress/config/
├── mainwp/
│   ├── company-mainwp-extension/
│   │   ├── company-mainwp-extension.php
│   │   └── src/
│   └── sample-plugin/
├── wayback/
│   ├── Dockerfile
│   ├── pyproject.toml
│   ├── requirements.lock (hoặc lockfile tương đương)
│   ├── src/recovery/
│   │   ├── cli.py
│   │   ├── config.py
│   │   ├── crawler/{cdx_client,snapshot_client}.py
│   │   ├── extraction/{article_extractor,html_sanitizer}.py
│   │   ├── publisher/{wordpress_client,media_service}.py
│   │   ├── repositories/
│   │   └── services/recovery_service.py
│   ├── migrations/
│   └── tests/fixtures/
├── data/wayback/
└── scripts/{setup,start,stop,healthcheck}.ps1
```

## 3. Part 01 — Infrastructure (1–2 ngày)

| ID | Task | Deliverable |
|---|---|---|
| INF-01 | Kiểm tra Docker Desktop/WSL2, dung lượng và port conflict | Preflight checklist |
| INF-02 | Initialize Git, .gitignore, .env.example | Project skeleton |
| INF-03 | MySQL 8.4 + named volume | Persistent DB |
| INF-04 | Initialize 5 DB/users với quyền theo từng DB; secret từ env | DB bootstrap |
| INF-05 | 4 WordPress instances, PHP 8.3, named volumes; pin image tags đã test | WP instances |
| INF-06 | Nginx reverse proxy, hosts file và internal DNS aliases; canonical URL nhất quán | Local routing |
| INF-07 | Healthchecks + depends_on service_healthy; hướng dẫn init DB lần đầu | Reliable startup |
| INF-08 | PowerShell setup/start/stop/healthcheck; setup phải idempotent | Scripts |
| INF-09 | Cài Theme GeneratePress trên Child sites; MainWP Dashboard riêng, tối thiểu plugin | Baseline |
| INF-10 | Test browser, service-to-service, REST auth, volume persistence | Gate INF |

| URL | Service | Database | DB user |
|---|---|---|---|
| mainwp.test | mainwp | mainwp | mainwp_user |
| site01.test | wordpress01 | wordpress01 | wp01_user |
| site02.test | wordpress02 | wordpress02 | wp02_user |
| site03.test | wordpress03 | wordpress03 | wp03_user |
| CLI only | wayback | wayback_recovery | wayback_user |

Hosts file Windows: map bốn *.test hostnames về 127.0.0.1; trong Docker, alias tương ứng tại Nginx. Bind proxy vào loopback, MySQL 3306 chỉ loopback nếu cần DBeaver. Không expose DB/WordPress container trực tiếp ra LAN. MySQL init scripts chỉ chạy khi volume DB mới; không xóa volume để rerun migration. WP_ENVIRONMENT_TYPE=local cho sandbox HTTP test nếu cần Application Password; production phải HTTPS và credential riêng. 

**Gate INF:** 4 WordPress truy cập được bằng cùng URL từ browser/containers; 5 databases đúng quyền; create/read REST test; restart không mất data; secret không commit. Chưa qua gate không bắt đầu integration test.

## 4. Part 02 — MainWP Central Management (2–3 ngày)

### Task breakdown

| ID | Task | Deliverable |
|---|---|---|
| MW-01 | Install MainWP Dashboard/Child bản tương thích, ghi version và pin test matrix | Baseline |
| MW-02 | Connect 3 Child sites qua HTTPS hoặc cấu hình local được hỗ trợ | Registry |
| MW-03 | Test sample plugin ZIP 1.0.0, upgrade 1.0.1, overwrite/activate | Native bulk deployment |
| MW-04 | Review chính xác bulk_settings_manager contract, permissions, response/rollback | Technical PoC |
| MW-05 | Register PHP extension và Gateway (mainwp_getsites/mainwp_fetchurlauthed) | Adapter |
| MW-06 | Implement allowed general settings, validation, preview và per-site status | Config service |
| MW-07 | Verify config read-back; nếu handler không khả thi dùng WP REST adapter với credential riêng | Verified change |
| MW-08 | Admin UI chọn sites, fields, apply; không generic remote command | UI |
| MW-09 | Test 3 sites, one offline, retry only failed, invalid input; check native ZIP version | Gate MW |

Scope settings: title, tagline, timezone, language, date format, time format. Chỉ cập nhật field được chọn; URL/home/siteurl, role, admin credentials ngoài scope. Backup trước deployment; lưu version plugin cũ và thao tác rollback thủ công khi cần. CI/CD ZIP API và auto rollback deferred. Không sử dụng license Pro hoặc sửa MainWP Core/Child. Internal handler contract chưa xác minh toàn bộ; không đoán payload.

**Gate MW:** 3 sites connected; một lần apply thay đổi config đúng trên cả 3; native ZIP upload/overwrite/activation thành công; xác minh version; lỗi một site không chặn site khác; không phát sinh license Pro hay patched Core/Child.

## 5. Part 03 — Wayback Recovery (Python, 3–5 ngày)

### Stack đã cập nhật

| Layer | Choice |
|---|---|
| Runtime | Python 3.12 slim, pin tested dependencies |
| HTTP | HTTPX |
| Article extraction | Trafilatura (candidate chính) |
| HTML/metadata and link handling | lxml |
| Sanitization | nh3 + explicit allowlist |
| Retry | Tenacity |
| Validation | Pydantic |
| Persistence | SQLAlchemy + PyMySQL, MySQL 8.4 |
| CLI | Typer |
| Tests | pytest |
| Fallback benchmark | Mozilla Readability trên fixture, không chạy Node service thường trực |

Không cần Scrapy/Playwright cho MVP nếu archive có HTML hữu ích. Không sử dụng AI hoặc tự bổ sung phần lịch sử bị mất. Trafilatura chọn dựa trên đánh giá chức năng, chưa benchmark trên domain thực tế.

### General-purpose recovery và orchestration

Một recovery engine dùng chung cho nhiều source domain và WordPress destination; mỗi job chỉ xử lý một cặp source/destination trong MVP, các job khác chạy tuần tự. Trafilatura là extractor chính, lxml và CSS selector theo domain là fallback; không cam kết mọi website đều trích xuất được. Thiết kế `RecoveryService` độc lập với CLI, để Phase 2 có thể thêm FastAPI và n8n mà không viết lại core. Không chạy FastAPI, n8n, browser automation hay Node service thường trực trong MVP.

### Execution tasks

| ID | Task | Deliverable |
|---|---|---|
| WB-01 | Python skeleton, CLI, Dockerfile, pinned dependencies, config validation | Runnable CLI |
| WB-02 | Migration schema và repositories, unique keys, job states | Durable state |
| WB-03 | CDX query domain/date filters, pagination/resumeKey, checkpoint | URL/snapshot candidates |
| WB-04 | Canonicalize URL, filter article candidates, group captures, choose snapshot and fallback | Candidate queue |
| WB-05 | HTTPX downloader: timeouts, low concurrency, maximum size, retry/backoff, cache | Raw HTML |
| WB-06 | Benchmark 20–50 labeled snapshots: Trafilatura vs Readability; compare completeness, precision, links, images, time | Extractor gate |
| WB-07 | Normalize article metadata, use lxml fallback selectors, classify errors/soft 404, sanitize HTML | Validated article |
| WB-08 | Resolve historical media paths, validate MIME/magic bytes/size, dedup, upload, rewrite URLs | Local WP images |
| WB-09 | WordPress REST adapter with per-site revocable app password and permission check | Auth + posts/media |
| WB-10 | Create draft, store source provenance + WP ID; optional categories, verified original date | Import |
| WB-11 | Idempotency/reconciliation before retry after unknown POST result; retry/resume from checkpoints | Safe resume |
| WB-12 | Summary report success/skipped/failed, missing images, reasons | Report |
| WB-13 | pytest fixture tests, integration test 50 authorized posts, restart + duplicate tests | Gate WB |

### Workflow

```mermaid
flowchart TD
    A[Input domain, dates, destination, rights] --> B[CDX discovery and checkpoint]
    B --> C[Group URL and select snapshot]
    C --> D[Download and cache archived HTML]
    D --> E[Extract + validate + sanitize]
    E --> F{Quality and rights gate}
    F -->|Pass| G[Recover media + rewrite links]
    F -->|Fail| H[Skip / manual review]
    G --> I[Reconcile + create WP draft]
    I --> J[Save mapping and verify]
    J --> K[Report and next item]
```

### Database design (logical)

- recovery_jobs: id, source_domain, date_range, destination_id, status, resume_key, timestamps, config.
- archived_urls: id, job_id, canonical_url, snapshot_timestamp, digest, status, retry_count, error; unique(job_id, canonical_url) for selected capture; optional snapshot_candidates table for alternates.
- articles: id, url_id, title, content_html, source_url, snapshot_url, nullable original_published_at, content_hash, quality_status, extractor_version.
- media_assets: id, destination_id, source_url, sha256, wp_media_id, wp_media_url, status; unique(destination_id, sha256).
- wordpress_mappings: id, destination_id, canonical_url_hash, wp_post_id (nullable during pending), deterministic import_slug/key, state, last_error; unique(destination_id, canonical_url_hash). A deterministic target slug plus lookup on uncertain create is required; no blind retry of POST. Verify source mapping, never overwrite unrelated posts.

### CLI interface (proposed, not implemented)

```powershell
docker compose run --rm wayback discover --domain example.com --from-year 2015 --to-year 2024 --limit 50
docker compose run --rm wayback recover --job-id JOB_ID --destination http://site01.test
docker compose run --rm wayback report --job-id JOB_ID
```

Initial config: concurrency 1, delay 3 seconds minimum between requests, timeout 60 seconds, maximum 3 attempts for transient failures, honor Retry-After and stop/back off when rate-limited. No bypass, proxy rotation or restricted captures. Size limits and allowlisted archive/target hosts; revalidate redirects and disallow arbitrary fetch targets, active HTML, executable files and unexpected media types. Keep credentials separate for each destination. If a publication date is unavailable leave it unknown and retain snapshot date separately; archive timestamp is not publication date. Record original author/source when available; retain attribution and permission notes. Publish mode draft only in MVP.

**Gate WB:** 50 authorized candidates tested (record eligible vs unavailable separately); target >=90% faithful extraction among accessible eligible fixture articles as a provisional quality goal, manual review for rest; zero duplicates after a second run; recovered media only; missing images logged; no invented content; no unsafe active HTML; job resumes after interruption; outcome counts reconcile to processed items. Zero automatic publish.

## 6. Sequence, estimate and gates

| Stage | ETA | Depends on |
|---|---|---|
| Infrastructure | 1–2 days | Docker preflight |
| MainWP | 2–3 days | Gate INF |
| Wayback | 3–5 days | Gate INF; target sites ready |
| Total | 6–10 developer-days | Subject to compatibility and archive quality |

Work serially for simplest MVP; after INF, both apps technically independent. First implement infrastructure, then MainWP native ZIP smoke test and settings PoC, then Python recovery. Cost: no paid add-ons or API fees planned, subject to Docker Desktop license eligibility and infrastructure/network costs.

## 7. Deferred scope

n8n (optional) + FastAPI job API, scheduled jobs, React dashboard, .NET/Go orchestration, multiple-domain concurrent jobs, S3 storage, AI extraction, scheduled publish, custom CI/CD release API, automatic rollbacks, production scale of 100 sites, SEO migration and advanced redirects. Evaluate after the two end-to-end PoCs.

## 8. Reference links

- Docker Compose networking: https://docs.docker.com/compose/how-tos/networking/
- MainWP Dashboard: https://github.com/mainwp/mainwp
- MainWP Child: https://github.com/mainwp/mainwp-child
- Extension example: https://github.com/mainwp/mainwp-hello-world-extension
- MainWP plugin management: https://docs.mainwp.com/sites/plugins/managing-plugins-with-mainwp
- Wayback CDX: https://github.com/internetarchive/wayback/blob/master/wayback-cdx-server/README.md
- Trafilatura: https://trafilatura.readthedocs.io/en/stable/
- WordPress posts: https://developer.wordpress.org/rest-api/reference/posts/
- WordPress media: https://developer.wordpress.org/rest-api/reference/media/
- WordPress settings: https://developer.wordpress.org/rest-api/reference/settings/
- WordPress Application Passwords: https://developer.wordpress.org/advanced-administration/security/application-passwords/
