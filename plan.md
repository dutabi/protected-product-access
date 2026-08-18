---
name: PDP Referer Param Gate
overview: Gate PDP bằng Referer domain; param tùy chọn. Cookie HMAC luôn gắn đúng 1 product vừa pass. Chỉ còn checkbox Cho phép xem lại (+ input số ngày).
todos:
  - id: rewrite-plan-md
    content: Ghi đè plugin/PLAN.md bằng plan Referer+Param (chỉ PDP, cookie HMAC, checkbox xem lại)
    status: completed
  - id: bootstrap
    content: "Plugin bootstrap + class Access: referer, param tùy chọn/AND/OR, cookie HMAC per-product + TTL xem lại"
    status: completed
  - id: admin-ui
    content: "Settings: repeater domain+preset, param+Và/Hoặc, category, checkbox xem lại + input số ngày"
    status: completed
  - id: hooks-scope
    content: Gate PDP + ẩn protected khỏi shop/search/sitemap/related/Store API; cart/checkout giữ nếu đã add
    status: completed
  - id: tests
    content: "Test: PDP gate, ẩn shop/search/sitemap, cart vẫn, F5, AND/OR, xem lại on/off"
    status: cancelled
isProject: false
---

# Protected Product Access — Plan: Referer + Param gate + ẩn danh sách

Thay thế plan visitor-binding / trust score. Phạm vi: **PDP bị chặn nếu không thỏa điều kiện** + **ẩn product bảo vệ khỏi mọi danh sách công khai**. Cart/checkout vẫn chạy nếu item đã vào giỏ.

File hiện tại [`plugin/PLAN.md`](plugin/PLAN.md) sẽ được ghi đè bằng nội dung plan này sau khi bạn duyệt.

---

## Đánh giá ý kiến (trước khi chốt thiết kế)

Ý tưởng cốt lõi đúng với mục tiêu PayPal: người mở permalink / copy link direct không thỏa điều kiện thì không xem được PDP. Admin khai **nguồn = domain** và **tên param (tùy chọn)**. Param để trống thì chỉ cần đúng nguồn.

Ba điểm phải chỉnh so với mô tả thô, nếu không plugin sẽ gãy hoặc vô dụng.

### 1. localStorage không dùng được — và dễ làm giả nhất

- PHP/WordPress **không đọc được** localStorage. Gate phải chạy lúc `template_redirect` (trước khi render). Chỉ **cookie** được gửi lên server.
- Nếu check bằng JS + localStorage: HTML sản phẩm vẫn trả về, PayPal/view-source vẫn thấy nội dung. Sai mục tiêu.
- localStorage sửa được trong DevTools trong 2 giây (`localStorage.setItem(...)`).

**Chốt: cấm localStorage.** Dùng cookie do **server set**, `HttpOnly + Secure + SameSite=Lax`, giá trị **ký HMAC** bằng secret chỉ có trên server.

Không có phương án “không thể làm giả”. Có phương án “không mint được nếu chưa pass điều kiện”:

- Attacker không biết secret → không tự tạo cookie hợp lệ.
- Attacker sửa cookie / bịa `ppa_ok=1` → chữ ký sai → reject.
- Vẫn copy được cookie từ máy buyer (cookie theft). Chấp nhận.

`document.cookie` / cookie thường không HttpOnly: JS và extension set được → coi như localStorage, loại.

### 2. Referer + param (chỉ kiểm tra tên) là cổng yếu — đủ cho case PayPal, không đủ chống curl

Điều kiện admin muốn:

- Nguồn: `facebook.com`, `google.com`, … (OR giữa các domain) — **bắt buộc nếu muốn chặn direct**
- Param: tùy chọn. Có thể **bỏ trống toàn bộ** nếu chỉ muốn thỏa mãn nguồn (ví dụ: vào từ facebook.com là đủ, không cần `?fbid=`).
- Nếu có nhập param: nhóm nguồn (nếu có) **VÀ** nhóm param phải cùng đúng. Radio Và/Hoặc chỉ áp dụng **trong** danh sách param.

PayPal / người paste URL lên Chrome: thường **không có** Referer Facebook, dù có `?fbid=` → **fail**. Đúng ý.

Nhưng Referer header **giả được**:

```bash
curl -H "Referer: https://facebook.com/" "https://shop.com/product/abc?fbid=1"
```

Param chỉ check **tên** (`fbid` có mặt, không check giá trị bí mật) nên `?fbid=1` là đủ.

Đây là đánh đổi đã hiểu: đơn giản, admin tự cấu hình, chặn người dùng trình duyệt bình thường. Không chống investigator kỹ thuật. Không verify `fbclid` phía Meta.

Referer còn **mất thật** ở nhiều buyer hợp lệ: in-app Facebook/Instagram, iOS ITP, `Referrer-Policy`, một số redirect ads. Cần domain mẫu gồm `l.facebook.com`, `lm.facebook.com`, `m.facebook.com`, `instagram.com` — không chỉ `facebook.com`.

### 3. Cookie sau khi pass — luôn đúng 1 product; thời hạn do checkbox xem lại

Nếu **mọi** lần mở PDP đều đòi Referer + param thì F5 (Referer thành chính site) tự khóa oan. Vì vậy lần đầu pass vẫn set cookie HMAC. **Cookie luôn gắn product vừa pass.** Product protected khác phải tự thỏa nguồn/param (hoặc đã từng pass riêng). Không có quyền “mở cả nhóm”.

- **Cho phép xem lại** (default: tắt): nếu bật, hiện input **số ngày được xem lại** (integer ≥ 1). Cookie persistent `Max-Age = N ngày`. Nếu tắt: cookie **session** (hết khi đóng trình duyệt) — F5 / đi shop rồi bấm lại **cùng product, cùng session** vẫn xem được; hôm sau phải thỏa điều kiện lại.

Đây là biên nhận đã thỏa điều kiện, không mint được nếu không có secret.

### 4. Ẩn cả trên danh sách (đã đổi — không còn lộ shop)

Protected product **không xuất hiện** trên mọi list công khai, kể cả khi visitor đã có cookie (cookie chỉ mở PDP, không “hiện lại” trên shop). Buyer vào từ ads thẳng tới PDP; không cần thấy sản phẩm trên `/shop`.

Ẩn khỏi:

- `/shop`, category, tag, attribute archive
- Search
- Related / upsell / cross-sell / widgets / shortcodes / product blocks
- Sitemap (core + Yoast/RankMath nếu có)
- REST + WooCommerce Store API list
- `noindex` trên PDP nếu ai đoán URL

Không ẩn:

- Cart / checkout / order received / email đơn — nếu buyer đã add sau khi pass PDP
- wp-admin / product editor
- Product thường (không thuộc category bảo vệ)

PayPal vào `/shop` không thấy tên/giá/ảnh sản phẩm nhạy cảm. Đoán permalink → 404 nếu chưa pass nguồn/param.

### 5. Vẫn cần chọn category (không khóa cả store)

Nếu áp dụng mọi sản phẩm, toàn bộ PDP shop chỉ vào được từ ads. Nên giữ: **chỉ category (hoặc product override) được bật bảo vệ** mới chạy gate. Product thường → PDP bình thường.

---

## Ý checkbox còn lại (đã xác nhận)

Đã **bỏ** “Cho phép xem sản phẩm khác”. Unlock luôn **per-product**: pass A không được mở B.

- **Cho phép xem lại:** tắt = chỉ phiên hiện tại (session: F5 / đi shop rồi quay lại **đúng A** khi browser còn mở thì được; đóng browser là mất). Bật = hiện input số ngày; trong N ngày mở lại A không cần nguồn/param.

## Điều kiện vào PDP (lần đầu, chưa có cookie)

Chỉ check những nhóm admin **đã cấu hình** (có ít nhất 1 dòng hợp lệ). Param được để trống.

```mermaid
flowchart TD
  req[Request PDP]
  cat{Product thuoc category bao ve?}
  staff{Admin hoac purchaser?}
  cookie{Cookie HMAC hop le cho dung product nay?}
  hasSrc{Co danh sach nguon?}
  src{Referer khop mot domain?}
  hasPar{Co danh sach param?}
  par{Param thoa AND hoac OR?}
  set[Set cookie HttpOnly da ky]
  allow[Allow 200]
  deny[404]

  req --> cat
  cat -->|No| allow
  cat -->|Yes| staff
  staff -->|Yes| allow
  staff -->|No| cookie
  cookie -->|Yes| allow
  cookie -->|No| hasSrc
  hasSrc -->|Yes| src
  src -->|No| deny
  src -->|Yes| hasPar
  hasSrc -->|No| hasPar
  hasPar -->|Yes| par
  par -->|No| deny
  par -->|Yes| set
  hasPar -->|No| set
  set --> allow
```

- **Nguồn (nhiều dòng, OR):** Referer host khớp đúng domain hoặc subdomain. `facebook.com` khớp `www.facebook.com`, `l.facebook.com`. `google.com` **không** khớp `google.com.vn`.
- **Param được để trống** (0 dòng) → bỏ qua nhóm param, radio Và/Hoặc không dùng. Chỉ cần nguồn.
- **Param nếu có:** chỉ nhập tên (`fbid`). Giá trị non-empty. OR = ít nhất một; AND = đủ tất cả.
- Cấu hình “chỉ nguồn”: `facebook.com` + param trống → từ Facebook vào `/product/abc` (không cần `?fbid=`) là pass. Direct / copy link / PayPal → 404.
- Cấu hình cả hai: đúng nguồn **và** đúng param.
- Chỉ param, nguồn trống: chỉ check query (URL copy kèm `?fbid=` sẽ pass). Cho phép.
- Cả hai trống: không điều kiện → PDP 200. Cảnh báo trên settings.

Cookie sau khi pass:

- “Xem lại” tắt: session + chỉ đúng product vừa pass.
- “Xem lại” bật N ngày: N ngày + chỉ đúng product vừa pass (và các product đã từng pass riêng, nếu cookie giữ danh sách id).

---

## Admin UI

**Nguồn**

- Repeater: mỗi dòng một domain, nút `+` thêm dòng, xóa từng dòng.
- Không nhận full URL. Nếu dán `https://facebook.com/ads/...` → strip thành `facebook.com` hoặc báo lỗi.
- Validate: hostname, không path, không IP bắt buộc (có thể cho phép), lowercase.
- **Danh sách mẫu** (chip, bấm là thêm vào repeater nếu chưa có): `facebook.com`, `instagram.com`, `l.facebook.com`, `lm.facebook.com`, `m.facebook.com`, `google.com`, `google.com.vn`, `googleadservices.com`, `pinterest.com`, `tiktok.com`, `youtube.com`, `bing.com`.
- Vẫn cho nhập tay domain khác.

**Param**

- Repeater tên param, nút `+`. **Được để trống** (0 dòng) = không check param, chỉ nguồn.
- Radio **Và | Hoặc** chỉ hiện / chỉ có tác dụng khi có ≥ 2 param.
- Placeholder: `fbid`, `fbclid`, `gclid`, …
- Gợi ý UI: “Để trống nếu chỉ cần khách đến từ nguồn (domain).”

**Quyền sau khi đã pass**

- Không có checkbox xem sản phẩm khác. Mỗi product phải pass điều kiện riêng.
- `Cho phép xem lại` — checkbox. Tắt: không hiện input ngày; cookie session. Bật: hiện input `Số ngày được xem lại` (number, min 1, max 365, default 7). Bỏ check thì ẩn input, không dùng số ngày đã nhập.

Admin JS: toggle `display` của input ngày theo checkbox xem lại.

**Khác**

- Category được bảo vệ (multi-select).
- Override per-product: Force protect / Force public.
- Không còn setting TTL riêng — TTL chỉ tồn tại khi “Cho phép xem lại” bật.

---

## Cookie — cách lưu không mint được

Không localStorage. Không cookie `allowed=1`.

Sau khi **cùng một request** pass các nhóm đang cấu hình (nguồn và/hoặc param):

- Tên: `ppa_g`
- `HttpOnly`, `Secure`, `SameSite=Lax`, `Path=/`
- Payload: `v1|{product_ids}|{exp}`
  - `product_ids`: danh sách id **đã từng pass từng cái** (pass A rồi pass B từ ads → cookie chứa A,B). Không có `scope=all`.
  - `exp`: nếu “xem lại” bật = `now + N days`; nếu tắt = `now + 24h` (trần an toàn) và cookie **không** set `Max-Age` (session cookie)
- Chữ ký: `hash_hmac('sha256', payload, wp_salt('auth') + option secret)`
- Cookie value: `base64url(payload) + '.' + sig`

Verify:

- Tách sig, `hash_equals`, `exp` chưa quá.
- PDP hiện tại có trong `product_ids` → allow; không có → 404 (trừ khi request này vừa pass nguồn/param, lúc đó append id rồi set lại cookie).

Hết hạn / đóng trình duyệt (khi không cho xem lại) → phải thỏa nguồn + param lại.

Staff (`manage_woocommerce`) luôn pass, không cần cookie.

Purchaser đã mua product đó: pass (tránh 404 khi xem lại đơn). Guest chưa mua + hết cookie → phải thỏa điều kiện lại.

---

## Hành vi 404 (PDP) + ẩn list

**PDP:** `template_redirect` khi `is_product()` (kể cả variation, `?p=ID` ra product).

404 giống product không tồn tại: `set_404` + `status_header(404)` + `nocache_headers` + template 404. Không 403, không chữ “protected”.

`Cache-Control: private, no-store` trên PDP protected.

**Danh sách:** loại mọi product protected khỏi query công khai, **không phụ thuộc cookie**.

- `pre_get_posts` / `woocommerce_product_query` — `post__not_in` hoặc tax query loại category bảo vệ (+ product force-protect, trừ force-public)
- Related/upsell/cross-sell filters
- `wp_sitemaps_posts_query_args` + filter Yoast/RankMath nếu plugin có
- Store API / shortcode / blocks: cùng exclusion
- `woocommerce_add_to_cart_validation`: chưa pass PDP thì không add qua `?add-to-cart=`
- Cart đã có item → checkout bình thường

Staff front-end: admin/shop manager vẫn thấy list + PDP (để preview). Buyer thường không thấy trên list.

---

## Khớp domain (chi tiết)

Với mỗi nguồn `facebook.com`:

- Lấy host từ header `Referer` (parse_url).
- Lowercase.
- Khớp nếu `host === source` hoặc `host` kết thúc bằng `.` + `source`.

Tin `CF-Connecting-IP` không liên quan (không dùng IP trong plan này). Chỉ Referer.

Không whitelist crawler. Facebook crawler không có param user + referer có thể 404 → preview ads dựa catalog/creative, không dựa scrape PDP.

---

## Cấu trúc plugin (greenfield, workspace đang trống)

Khi implement (sau khi duyệt plan):

- `protected-product-access.php` — bootstrap, check WooCommerce
- `includes/class-plugin.php` — hooks
- `includes/class-settings.php` — UI nguồn/param/category + checkbox xem lại + input ngày
- `includes/class-access.php` — referer, param AND/OR, cookie sign/verify per-product + TTL, 404
- `includes/class-visibility.php` — ẩn protected khỏi shop/search/sitemap/related/API
- `includes/class-admin-presets.php` — danh sách domain mẫu
- `assets/admin.js` + `admin.css` — repeater `+`, chip preset, hiện/ẩn input số ngày
- `uninstall.php` — xóa option + secret, không cần custom table

Không bảng `wp_ppa_grants`. Không trust score. Không click-id binding.

---

## Việc loại khỏi plan cũ

- Visitor identity / trust score / IP / UA
- First-bind click ID
- HMAC ad token `?ppa=`
- Checkbox xem sản phẩm khác / trust score
- Custom DB grants

---

## Kiểm thử bắt buộc

1. Product không protected → PDP 200 luôn.
2. Protected, mở `/product/abc` không Referer không param → 404 (khi có cấu hình nguồn).
3. Có nguồn + có param: `?fbid=xyz` không Referer Facebook → 404.
3b. Có nguồn, **param trống**: Referer `https://l.facebook.com/` không query → 200 + set cookie.
3c. Có nguồn, param trống: mở `/product/abc` không Referer → 404.
4. Có nguồn + có param: Referer `https://l.facebook.com/` + `?fbid=xyz` → 200 + set cookie.
5. Cùng trình duyệt, F5 không query string → 200 (cookie session hoặc persistent đều giữ trong session).
6. Cookie product A, mở product B protected (không điều kiện mới) → 404.
6b. Pass B riêng (đúng nguồn/param) → 200; cookie lúc này có A và B.
6c. “Xem lại” **tắt**: đóng hết trình duyệt, mở lại A không điều kiện → 404.
6d. “Xem lại” **bật**, N=7: ngày 3 không điều kiện → 200; sau ngày 7 → 404.
7. Copy cookie sang trình duyệt khác: nếu copy nguyên cookie đã ký → 200 (limitation); cookie bịa `ok=1` → 404.
8. localStorage set tùy ý → không ảnh hưởng (server không đọc).
9. Referer `https://evil.com` + `?fbid=xyz` → 404.
10. `google.com` không cho pass khi Referer `google.com.vn` (phải có dòng nguồn riêng).
11. Hai param OR: chỉ cần một; AND: thiếu một → 404.
12. `/shop`, category, search, sitemap: **không** hiện product protected. Product thường vẫn hiện.
12b. Cart/checkout: 200 nếu item đã add sau khi pass PDP.
12c. Store API/blocks list: không trả product protected.
13. Admin xem PDP → 200.
14. Chip `facebook.com` thêm đúng một dòng, không trùng.

---

## Rủi ro còn lại (nêu rõ, không giấu)

- curl + Referer giả + `?fbid=1` vẫn vào được PDP lần đầu rồi lấy cookie đã ký.
- Ảnh CDN / attachment URL vẫn có thể public.
- In-app ads mất Referer → buyer thật bị 404; giảm bằng preset subdomain Facebook.
- Cookie theft = vào được đúng các product đã unlock (PDP), trong session hoặc N ngày.
- Feed plugin (Facebook catalog, Google Merchant) nếu đang export category bảo vệ — cảnh báo admin, v1 không tự tắt mọi feed.
