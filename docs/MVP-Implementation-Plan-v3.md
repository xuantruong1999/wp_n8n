# WordPress Automation — MVP Implementation Plan v3

**Ngày cập nhật:** 30/12/2026
**Project root:** `C:\Users\TruongNguyen\Sources\mvp`
**Thay thế:** `MVP-Implementation-Plan-v2.md` (29/12/2026)
**Trạng thái:** Kế hoạch triển khai. Chưa có implementation hay kết quả test thực tế. Các điểm ghi "cần xác nhận" là chưa được kiểm chứng trên source hoặc môi trường chạy.

## 0. Thay đổi so với v2

| # | Thay đổi | Lý do |
|---|---|---|
| 1 | Đổi settings hàng loạt dùng **companion plugin** qua hook `mainwp_child_extra_execution`, bỏ `bulk_settings_manager` | `bulk_settings_manager` là handler của extension Pro, không có tài liệu; mình không sở hữu contract |
| 2 | Companion plugin thay cho `sample-plugin` trong test deploy ZIP | Một lần deploy vừa test tính năng ZIP vừa cài thứ cần dùng |
| 3 | Thêm **Stage 1: hai spike** trước khi hoàn thiện hạ tầng | Hai rủi ro lớn nhất (kênh settings của MainWP, chất lượng trích xuất) đang nằm cuối plan v2 |
| 4 | Định nghĩa cụ thể "trích xuất đúng" cho Gate WB | v2 ghi ≥90% nhưng không có cách đo |
| 5 | Benchmark Mozilla Readability chuyển thành phương án dự phòng | Thêm toolchain Node vào ước tính 3–5 ngày; Trafilatura đã có fallback nội bộ |
| 6 | Thêm service `wpcli` one-shot | Image `wordpress` không tự cài core, plugin, theme, application password |
| 7 | Bổ sung các chi tiết kỹ thuật: port 80, init script `.sh`, `pymysql[rsa]`, hash cho unique key, modifier `id_`, `status=any`, language pack, cơ chế backup | Các lỗi sẽ gặp khi build |
| 8 | Ước tính 8–12 ngày (v2: 6–10) | WB-08 và WB-11 thường vượt ước tính |

## 1. Quyết định kiến trúc

- Một monorepo và một Docker Compose dùng chung cho hai MVP.
- MySQL 8.4 LTS duy nhất, 5 database và 5 application user riêng. Không dùng MariaDB, SQLite, XAMPP hoặc n8n trong MVP.
- **MVP 01:** MainWP Dashboard Free + extension PHP tự viết bên Dashboard + companion plugin tự viết bên site con. Không fork, không sửa MainWP Core/Child, không dùng license Pro.
- **MVP 02:** Python 3.12 + Trafilatura + lxml, chạy CLI one-shot.
- WordPress PHP 8.3 Apache; GeneratePress Free và Gutenberg cho các site đích.
- Không dùng AI, React, AWS, Redis, message broker, microservices hoặc CI/CD deployment trong MVP.
- Chỉ crawl và tái xuất bản nội dung có quyền sử dụng; chỉ tạo draft; không clone giao diện nguồn.

```mermaid
flowchart TD
    A[Administrator] --> P[Nginx local proxy]
    P --> M[MainWP Dashboard + extension tự viết]
    P --> S1[WordPress 01 + Child + companion]
    P --> S2[WordPress 02 + Child + companion]
    P --> S3[WordPress 03 + Child + companion]
    M --> S1 & S2 & S3
    W[Python Wayback CLI] --> IA[Wayback CDX và snapshots]
    W --> P
    C[wpcli one-shot] --> M & S1 & S2 & S3
    M --> D[(MySQL 8.4)]
    S1 & S2 & S3 --> D
    W --> D
```

**8 service trong Compose:** `nginx`, `mysql`, `mainwp`, `wordpress01`, `wordpress02`, `wordpress03` chạy thường trực; `wpcli` và `wayback` chạy one-shot theo lệnh.

Dùng network alias tại Nginx để browser và container truy cập cùng một hostname. Local HTTP chỉ dùng credential test. Nếu MainWP yêu cầu HTTPS hoặc chặn private host, cấu hình local TLS với CA tin cậy; không tắt xác thực TLS hay SSRF protection.

## 2. Project structure

```text
mvp/
├── README.md
├── docker-compose.yml
├── .env.example
├── .gitignore
├── docs/
│   └── MVP-Implementation-Plan-v3.md      (chuyển vào đây ở INF-02)
├── infrastructure/
│   ├── mysql/init/                        (script .sh, đọc secret từ env)
│   ├── nginx/nginx.conf
│   └── wordpress/config/
├── mainwp/
│   ├── company-mainwp-extension/          (cài trên Dashboard)
│   │   ├── company-mainwp-extension.php
│   │   └── src/
│   └── company-mainwp-companion/          (cài trên site con, deploy bằng ZIP)
│       └── company-mainwp-companion.php
├── wayback/
│   ├── Dockerfile
│   ├── pyproject.toml
│   ├── requirements.lock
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

## 3. Trình tự và ước tính

| Stage | Nội dung | ETA | Phụ thuộc |
|---|---|---|---|
| 0 | Hạ tầng tối thiểu: MySQL + Nginx + Dashboard + 1 site con | 0,5–1 ngày | Docker preflight |
| 1 | Spike MainWP và spike Wayback | 1 ngày | Stage 0; domain nguồn cho spike Wayback |
| 2 | Hoàn thiện hạ tầng: 3 site, scripts, Gate INF | 1 ngày | Stage 0 |
| 3 | MainWP Central Management | 2–3 ngày | Gate INF, spike MainWP qua |
| 4 | Wayback Recovery | 4–6 ngày | Gate INF, spike Wayback qua |
| | **Tổng** | **8–12 ngày công** | Tùy tương thích và chất lượng archive |

Làm tuần tự. Sau Gate INF, Stage 3 và Stage 4 độc lập về kỹ thuật. Chi phí: không có add-on trả phí hay phí API; cần xác nhận license Docker Desktop của công ty.

## 4. Stage 0 và Stage 2 — Infrastructure

| ID | Task | Stage | Deliverable |
|---|---|---|---|
| INF-01 | Kiểm tra Docker Desktop/WSL2, dung lượng, port 80 và 3306 | 0 | Preflight checklist |
| INF-02 | `git init`, `.gitignore`, `.env.example`; chuyển plan vào `docs/` | 0 | Project skeleton |
| INF-03 | MySQL 8.4 + named volume | 0 | Persistent DB |
| INF-04 | Tạo 5 DB và 5 user bằng init script `.sh`, quyền theo từng DB, secret từ env | 0 | DB bootstrap |
| INF-05 | Dashboard + site01 (Stage 0); thêm site02, site03 (Stage 2). PHP 8.3, named volume, pin image tag đã test | 0, 2 | WP instances |
| INF-06 | Nginx reverse proxy, hosts file, network alias; canonical URL nhất quán | 0 | Local routing |
| INF-07 | Service `wpcli`: cài core, plugin, theme, tạo application password; chạy lại không gây lỗi | 0 | Idempotent provisioning |
| INF-08 | Healthcheck + `depends_on: service_healthy` | 2 | Reliable startup |
| INF-09 | PowerShell `setup/start/stop/healthcheck`; `setup` idempotent | 2 | Scripts |
| INF-10 | GeneratePress trên site con; Dashboard riêng, tối thiểu plugin | 2 | Baseline |
| INF-11 | Test browser, service-to-service, REST auth, volume persistence | 2 | Gate INF |

| URL | Service | Database | DB user |
|---|---|---|---|
| mainwp.test | mainwp | mainwp | mainwp_user |
| site01.test | wordpress01 | wordpress01 | wp01_user |
| site02.test | wordpress02 | wordpress02 | wp02_user |
| site03.test | wordpress03 | wordpress03 | wp03_user |
| CLI only | wayback | wayback_recovery | wayback_user |

**Chi tiết cần làm đúng:**

- **Port:** bind proxy vào `127.0.0.1:80`. Nếu port 80 đã bị chiếm (IIS), chọn port khác và cho Nginx lắng nghe **cùng port đó bên trong network**, để URL từ browser và từ container giống hệt nhau.
- **Hosts file Windows:** map 4 hostname `*.test` về `127.0.0.1` (cần quyền admin, người dùng tự sửa).
- **MySQL init:** file `.sql` không đọc được biến môi trường, nên dùng `.sh`. Init script chỉ chạy khi volume mới; không xóa volume để chạy lại migration.
- **MySQL 8.4 auth:** mặc định `caching_sha2_password`. WordPress PHP 8.3 hỗ trợ sẵn; phía Python cần `pymysql[rsa]`.
- **WP-CLI:** chạy image `wordpress:cli` với `user: "33:33"` để file tạo ra thuộc `www-data` của image Apache.
- **Application Password qua HTTP:** đặt `WP_ENVIRONMENT_TYPE=local` cho sandbox. Production phải HTTPS và credential riêng.
- **Mạng:** MySQL 3306 chỉ bind loopback nếu cần DBeaver. Không expose DB hay WordPress container ra LAN.

**Gate INF:** 4 WordPress truy cập được bằng cùng URL từ browser và từ container; 5 database đúng quyền; tạo và đọc được một post qua REST; restart không mất dữ liệu; `setup` chạy hai lần liên tiếp không lỗi; không có secret trong Git. Chưa qua gate thì chưa bắt đầu Stage 3 và Stage 4.

## 5. Stage 1 — Hai spike (1 ngày)

Mục đích: biết sớm hai điểm chưa được kiểm chứng trước khi đầu tư vào phần còn lại.

### Spike MW — kênh settings của MainWP (nửa ngày)

- **Làm gì:** trên Dashboard + site01, viết extension tối thiểu gọi `mainwp_fetchurlauthed` với hành động `extra_execution`, và companion plugin tối thiểu hook `mainwp_child_extra_execution` để đổi `blogdescription`.
- **Cần xác nhận:** tên hook, tên hành động và định dạng tham số trên version MainWP Child đã pin (đọc source, không đoán payload).
- **Qua:** đổi được tagline của site01 từ Dashboard và đọc lại đúng giá trị.
- **Không qua:** chuyển sang adapter REST `/wp/v2/settings` với application password riêng cho từng site, lưu bên Dashboard. Endpoint này có tài liệu và bao đủ 6 field trong scope. Cập nhật MW-05 đến MW-07 tương ứng.

**Kết quả (30/12/2026): QUA.** Môi trường: MainWP Dashboard 6.5.5, MainWP Child 6.5.2, WordPress 7.2, PHP 8.3.

- Hook `mainwp_child_extra_execution` có trong Child (`class-mainwp-child-callable.php`), hành động `extra_execution`.
- Extension gọi `mainwp_fetchurlauthed` từ Dashboard, companion plugin đổi `blogdescription` trên site01; giá trị đọc lại trên site01 khớp.
- Field ngoài allowlist (`siteurl`) gửi kèm bị từ chối và không đổi.
- Site id không tồn tại trả về lỗi, không gửi request nào.
- Chưa test: giao diện admin, nhiều site, site offline. Các phần này thuộc Stage 3.

**Phát hiện khi làm spike:**

- MainWP Child **tự tắt** nếu không được kết nối với Dashboard trong 20 phút sau khi kích hoạt (option `mainwp_child_ttl_active_unconnected_site`). `setup.ps1` vì vậy kết nối site ngay trong cùng lần chạy với bước kích hoạt.
- Kết nối site làm được bằng hook `mainwp_addsite` của MainWP, không cần thao tác tay trong wizard.
- Client `mysql` trong image `wordpress:cli` không hỗ trợ `caching_sha2_password`, nên `wp db query` không dùng được với MySQL 8.4; truy vấn qua `wp eval` và `\`.

### Spike WB — chất lượng trích xuất (nửa ngày)

- **Làm gì:** lấy khoảng 10 snapshot bài viết của **domain nguồn thật**, chạy Trafilatura, so với nội dung gán nhãn thủ công theo định nghĩa ở mục 7.
- **Qua (≥8/10 đạt):** tiếp tục Stage 4 như plan.
- **Trung bình (5–7/10):** thêm selector theo domain vào scope, ước tính lại Stage 4.
- **Không qua (<5/10, hoặc trang render bằng JavaScript, hoặc snapshot thiếu nội dung):** dừng, lập lại kế hoạch Part 03 trước khi viết thêm code.

## 6. Stage 3 — MainWP Central Management (2–3 ngày)

### Thành phần tự viết

| Thành phần | Nơi cài | Trách nhiệm |
|---|---|---|
| `company-mainwp-extension` | Dashboard | UI chọn site và field, validate đầu vào, gửi lệnh, hiển thị kết quả từng site, retry site lỗi |
| `company-mainwp-companion` | Mỗi site con | Nhận lệnh qua hook của MainWP Child, kiểm tra allowlist, validate lại, đổi option, trả giá trị cũ và mới |

Đây là thao tác **apply** do admin chủ động thực hiện, không phải đồng bộ tự động liên tục.

### Scope settings

| Field | Option WordPress | Validate |
|---|---|---|
| Title | `blogname` | Chuỗi không rỗng, giới hạn độ dài |
| Tagline | `blogdescription` | Chuỗi, giới hạn độ dài |
| Timezone | `timezone_string` | Nằm trong `timezone_identifiers_list()` |
| Language | `WPLANG` | Locale hợp lệ; cài language pack nếu thiếu, báo lỗi nếu không tải được |
| Date format | `date_format` | Chuỗi định dạng PHP hợp lệ |
| Time format | `time_format` | Chuỗi định dạng PHP hợp lệ |

Chỉ cập nhật field được chọn. Ngoài scope: `siteurl`, `home`, role, credential admin, và mọi dạng lệnh từ xa tổng quát. Companion plugin từ chối mọi field không nằm trong allowlist.

### Task breakdown

| ID | Task | Deliverable |
|---|---|---|
| MW-01 | Cài MainWP Dashboard và Child bản tương thích; ghi version, pin test matrix | Baseline |
| MW-02 | Kết nối 3 site con | Registry |
| MW-03 | Deploy companion plugin ZIP 1.0.0 bằng tính năng có sẵn của MainWP; nâng lên 1.0.1; overwrite và activate | Native bulk deployment |
| MW-04 | Đăng ký extension bên Dashboard; lấy danh sách site qua `mainwp_getsites` | Extension skeleton |
| MW-05 | Định nghĩa contract lệnh: tên hành động, field, giá trị, phiên bản; định dạng phản hồi từng field | Contract có version |
| MW-06 | Companion plugin: allowlist, validate, đổi option, cài language pack, trả giá trị cũ và mới | Config handler |
| MW-07 | Extension: validate trước khi gửi, gửi từng site, đọc lại để xác nhận, lưu trạng thái từng site | Verified change |
| MW-08 | Admin UI: chọn site, chọn field, preview, apply, retry chỉ site lỗi | UI |
| MW-09 | Chạy kịch bản test bên dưới | Gate MW |

### Kịch bản test

1. Kết nối 3 site con vào Dashboard.
2. Deploy companion plugin 1.0.0 lên cả 3 site, rồi nâng lên 1.0.1; xác minh version trên từng site.
3. Apply timezone và tagline lên cả 3 site; đọc lại thấy đúng trên cả 3.
4. Tắt 1 site rồi apply: 2 site còn lại thành công, site tắt báo lỗi riêng.
5. Bật lại site đó, retry chỉ site lỗi; kết quả đúng.
6. Nhập timezone không tồn tại: bị từ chối ở Dashboard, không site nào bị đổi.
7. Gửi một field ngoài allowlist trực tiếp tới companion plugin: bị từ chối.

**Tiến độ (31/12/2026):** MW-04 đến MW-08 đã làm xong và test end-to-end trên **ba** site con bằng `scripts\test-settings-page.ps1` (91 kiểm tra, đạt trên PowerShell 5.1 và 7): kịch bản 1 đến 6, request thiếu nonce, và giá trị chỉ một site chấp nhận. Phạm vi đã mở rộng theo yêu cầu: ngoài 6 field General, trang quản lý thêm Writing, Reading, Discussion, Media và Permalinks (khai báo trong `class-company-mainwp-settings-schema.php` của companion plugin, contract v2), và hiện giá trị hiện tại của từng site. Chưa làm: deploy companion plugin bằng ZIP của MainWP (MW-03; hiện `setup.ps1` copy plugin từ repo), kiểm tra giao diện trên trình duyệt thật, Gate INF (pin image tag, script start/stop).

Khác với thiết kế ban đầu: quy tắc validate chỉ nằm ở companion plugin. Trước khi ghi, extension gọi chế độ `preview` trên mọi site đã chọn; nếu có site trả về giá trị không hợp lệ thì không site nào bị đổi. Cách này tránh lặp quy tắc ở hai nơi và cho thấy giá trị hiện tại của từng site.

**Backup trước deployment:** `mysqldump` database của site và giữ file ZIP version cũ. Rollback thủ công. CI/CD ZIP API và rollback tự động nằm ngoài MVP.

**Gate MW:** 7 kịch bản trên đều đạt; lỗi một site không chặn site khác; không phát sinh license Pro; MainWP Core và Child không bị sửa.

## 7. Stage 4 — Wayback Recovery (Python, 4–6 ngày)

### Stack

| Layer | Lựa chọn |
|---|---|
| Runtime | Python 3.12 slim, pin dependency đã test |
| HTTP | HTTPX |
| Trích xuất bài viết | Trafilatura (bật giữ link, ảnh, định dạng; xác nhận tham số theo version đã pin) |
| HTML, metadata, link | lxml |
| Sanitization | nh3 + allowlist tường minh |
| Retry | Tenacity |
| Validation | Pydantic |
| Persistence | SQLAlchemy + `pymysql[rsa]`, MySQL 8.4 |
| CLI | Typer |
| Tests | pytest |

Không dùng Scrapy hay Playwright nếu archive có HTML dùng được. Không dùng AI, không tự bổ sung nội dung bị mất. Benchmark với Mozilla Readability chỉ chạy nếu Trafilatura không qua gate.

**Giới hạn đã biết:** HTML đầu ra của Trafilatura được đơn giản hóa (mất class, embed và một số caption). "Trích xuất đúng" trong MVP nghĩa là đúng văn bản và ảnh, không phải đúng bố cục.

### Định nghĩa "trích xuất đúng"

Một bài được tính là đúng khi đạt cả ba điều kiện, so với bản gán nhãn thủ công được tạo **trước** khi chạy extractor:

1. **Tiêu đề** khớp sau khi chuẩn hóa khoảng trắng.
2. **Thân bài** có độ tương đồng văn bản ≥ 0,95 sau khi chuẩn hóa.
3. **Không có khối boilerplate** trong kết quả: menu, footer, bài liên quan, bình luận, quảng cáo.

Ảnh được đếm riêng (tìm thấy, khôi phục được, thiếu) và không tính vào tỷ lệ này.

### Kiến trúc

Một recovery engine dùng chung cho nhiều domain nguồn và nhiều site đích. Mỗi job xử lý một cặp nguồn/đích; các job chạy tuần tự. `RecoveryService` độc lập với CLI để Phase 2 có thể thêm FastAPI mà không viết lại core.

### Task breakdown

| ID | Task | Deliverable |
|---|---|---|
| WB-01 | Python skeleton, CLI, Dockerfile, dependency đã pin, validate config | Runnable CLI |
| WB-02 | Migration schema, repositories, unique key, job state | Durable state |
| WB-03 | CDX query: lọc domain và ngày, `statuscode:200`, `mimetype:text/html`; pagination/resumeKey; checkpoint | URL và snapshot candidates |
| WB-04 | Canonicalize URL, lọc ứng viên bài viết, nhóm capture, chọn snapshot và snapshot dự phòng | Candidate queue |
| WB-05 | Downloader HTTPX: lấy bản gốc bằng modifier `id_`, timeout, giới hạn kích thước, retry/backoff, cache | Raw HTML |
| WB-06 | Gán nhãn 20–50 snapshot, đo Trafilatura theo định nghĩa trên | Extractor gate |
| WB-07 | Chuẩn hóa metadata, selector lxml dự phòng theo domain, phân loại lỗi và soft 404, sanitize HTML | Validated article |
| WB-08 | Khôi phục ảnh từ archive, kiểm tra MIME, magic bytes, kích thước; dedup; upload; viết lại URL | Ảnh nằm trên WP đích |
| WB-09 | Adapter WordPress REST với application password riêng từng site, có thể thu hồi; kiểm tra quyền | Auth + posts/media |
| WB-10 | Tạo draft, lưu nguồn gốc và WP ID; category tùy chọn; ngày gốc chỉ khi xác minh được | Import |
| WB-11 | Đối soát trước khi retry sau một POST không rõ kết quả, cho cả post và media; resume từ checkpoint | Safe resume |
| WB-12 | Báo cáo: thành công, bỏ qua, lỗi, ảnh thiếu, lý do | Report |
| WB-13 | pytest trên fixture; integration test 50 bài có quyền; test restart và chạy lần hai | Gate WB |

### Workflow

```mermaid
flowchart TD
    A[Input: domain, khoảng ngày, site đích, ghi chú quyền] --> R{Quyền sử dụng đã xác nhận?}
    R -->|Không| X[Từ chối tạo job]
    R -->|Có| B[CDX discovery + checkpoint]
    B --> C[Nhóm URL, chọn snapshot]
    C --> D[Tải và cache HTML gốc]
    D --> E[Trích xuất + validate + sanitize]
    E --> F{Đạt chất lượng?}
    F -->|Đạt| G[Khôi phục ảnh + viết lại link]
    F -->|Không| H[Bỏ qua / review thủ công]
    G --> I[Đối soát + tạo WP draft]
    I --> J[Lưu mapping và xác minh]
    J --> K[Báo cáo, bài tiếp theo]
```

Quyền sử dụng được kiểm tra **một lần khi tạo job**, không phải theo từng bài.

### Database design (logical)

- **recovery_jobs:** id, source_domain, date_range, destination_id, rights_note, status, resume_key, config, timestamps.
- **archived_urls:** id, job_id, canonical_url, canonical_url_hash, snapshot_timestamp, digest, status, retry_count, error; `unique(job_id, canonical_url_hash)`. Bảng `snapshot_candidates` tùy chọn cho snapshot dự phòng.
- **articles:** id, url_id, title, content_html, source_url, snapshot_url, original_published_at (nullable), content_hash, quality_status, extractor_version.
- **media_assets:** id, destination_id, source_url, sha256, wp_media_id, wp_media_url, status; `unique(destination_id, sha256)`.
- **wordpress_mappings:** id, destination_id, canonical_url_hash, wp_post_id (nullable khi pending), import_slug, state, last_error; `unique(destination_id, canonical_url_hash)`.

Unique key dùng cột hash (SHA-256) thay cho cột URL: URL kiểu utf8mb4 dài vượt giới hạn 3072 byte của khóa InnoDB.

**Chống trùng:** slug đích được sinh xác định từ URL nguồn. Sau một POST không rõ kết quả, tra theo slug với `status=any` (mặc định REST chỉ tìm bài đã publish, sẽ bỏ sót draft) rồi mới quyết định tạo lại. Không retry POST mù. Không ghi đè bài không do tool tạo ra.

### CLI (đề xuất, chưa implement)

```powershell
docker compose run --rm wayback discover --domain example.com --from-year 2015 --to-year 2024 --limit 50
docker compose run --rm wayback recover --job-id JOB_ID --destination http://site01.test
docker compose run --rm wayback report --job-id JOB_ID
```

### Cấu hình và giới hạn

- Concurrency 1, tối thiểu 3 giây giữa các request, timeout 60 giây, tối đa 3 lần thử cho lỗi tạm thời; tuân thủ `Retry-After`, dừng hoặc giãn khi bị rate-limit.
- Không bypass, không xoay proxy, không lấy capture bị hạn chế.
- Allowlist host archive và host đích; kiểm tra lại sau redirect; không fetch đích tùy ý.
- Chặn HTML chủ động, file thực thi và loại media ngoài dự kiến; giới hạn kích thước.
- Credential riêng cho từng site đích.
- Ngày xuất bản không xác định được thì để trống; ngày snapshot lưu riêng và không dùng làm ngày xuất bản.
- Ghi lại tác giả và nguồn gốc khi có; giữ ghi chú quyền sử dụng.
- Chỉ tạo draft.

**Gate WB:** test 50 ứng viên có quyền (ghi riêng số đủ điều kiện và số không lấy được); ≥90% bài đủ điều kiện đạt định nghĩa "trích xuất đúng", phần còn lại review thủ công; chạy lần hai không tạo bài hay ảnh trùng; chỉ dùng ảnh khôi phục được, ảnh thiếu có log; không có nội dung tự thêm; không có HTML chủ động; job tiếp tục được sau khi bị ngắt; tổng các kết quả khớp số bài đã xử lý; không có bài nào tự động publish.

## 8. Việc còn mở

| # | Việc | Ai | Chặn stage nào |
|---|---|---|---|
| 1 | Domain nguồn có quyền sử dụng và khoảng năm cần khôi phục | Người dùng | Spike WB, Stage 4 |
| 2 | Xác nhận Docker Desktop đã cài và công ty có license | Người dùng | Stage 0 |
| 3 | Sửa hosts file (cần quyền admin) | Người dùng | Stage 0 |
| 4 | Ai gán nhãn 20–50 snapshot cho WB-06 | Người dùng | WB-06 |
| 5 | ~~Xác nhận hook `mainwp_child_extra_execution`~~ Đã xác nhận, spike MW qua (30/12/2026) | Spike MW | Không còn chặn |

## 9. Deferred scope

n8n và FastAPI job API, scheduled job, React dashboard, orchestration bằng .NET/Go, nhiều job chạy song song, S3, AI extraction, scheduled publish, CI/CD release API, rollback tự động, quy mô production 100 site, SEO migration và redirect nâng cao. Đánh giá lại sau khi hai MVP chạy end-to-end.

## 10. Reference links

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
