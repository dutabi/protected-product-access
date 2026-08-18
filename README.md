# Protected Product Access

Plugin WooCommerce: bảo vệ trang chi tiết sản phẩm theo nguồn (Referer) và/hoặc param URL, ẩn khỏi danh sách công khai, và tùy chọn chặn cả website theo quốc gia.

**[Tải plugin (ZIP)](https://github.com/dutabi/protected-product-access/archive/refs/heads/main.zip)**

---

## Mục lục

- [Yêu cầu](#yêu-cầu)
- [Cài đặt](#cài-đặt)
- [Chức năng chính](#chức-năng-chính)
- [Cấu hình chi tiết](#cấu-hình-chi-tiết)
- [Cách hoạt động](#cách-hoạt-động)
- [Gợi ý cấu hình nhanh](#gợi-ý-cấu-hình-nhanh)
- [Lưu ý](#lưu-ý)

---

## Yêu cầu

- WordPress 6.0 trở lên
- PHP 8.1 trở lên
- WooCommerce 8.0 trở lên (bắt buộc)

---

## Cài đặt

### Cách 1 — Upload ZIP (khuyến nghị)

1. Tải [protected-product-access.zip](https://github.com/dutabi/protected-product-access/archive/refs/heads/main.zip)
2. Vào **Plugins → Add New → Upload Plugin**, chọn file zip
3. Bấm **Install Now** rồi **Activate**
4. Đảm bảo WooCommerce đã được kích hoạt
5. Vào **WooCommerce → Product Access** để cấu hình

### Cách 2 — Copy thư mục

Giải nén và copy thư mục `protected-product-access` vào `wp-content/plugins/`, rồi kích hoạt trong **Plugins**.

---

## Chức năng chính

### Bảo vệ sản phẩm

- **Ẩn** khỏi shop, danh mục, tìm kiếm, related, sitemap
- **Không mở** trang chi tiết nếu vào trực tiếp / copy link
- **Chỉ mở** khi thỏa nguồn và/hoặc param đã cấu hình

### Chặn quốc gia

- Bật rồi chọn một hoặc nhiều quốc gia
- Khách từ quốc gia đó → frontend **403**
- `/wp-admin` và `wp-login.php` không bị chặn
- Dùng WooCommerce Geolocation (cùng `WC_Geolocation`)

> Sau khi vào được sản phẩm bảo vệ, plugin lưu cookie HttpOnly để khách xem lại trong phiên trình duyệt (hoặc theo số ngày nếu bật **Cho phép xem lại**).

---

## Cấu hình chi tiết

Vào **WooCommerce → Product Access**.

### Danh mục bảo vệ

Chọn các danh mục sản phẩm cần bảo vệ. Có thể tìm và chọn nhiều danh mục.

Sản phẩm trong danh mục này bị ẩn khỏi danh sách công khai và chỉ xem chi tiết khi thỏa điều kiện nguồn/param.

### Nguồn (domain)

Nhập domain khách được phép đến từ đó, ví dụ:

- `facebook.com`
- `instagram.com`
- `google.com`
- `l.facebook.com`

Có thể bấm chip mẫu để thêm nhanh, hoặc nhập tay. Không cần dán URL đầy đủ.

Plugin khớp đúng domain hoặc subdomain (ví dụ `facebook.com` khớp `www.facebook.com`, `l.facebook.com`).

### Param URL

Tùy chọn — để trống nếu chỉ cần đúng nguồn.

Ví dụ tên param: `fbid`, `fbclid`, `gclid`.

Nếu có từ 2 param trở lên, chọn:

| Logic | Ý nghĩa |
|-------|---------|
| **Hoặc** | Chỉ cần một param có giá trị |
| **Và** | Phải đủ tất cả param |

### Cho phép xem lại

| Trạng thái | Hành vi |
|------------|---------|
| **Tắt** | Chỉ giữ quyền trong phiên trình duyệt (đóng browser là mất) |
| **Bật** | Nhập số ngày (1–365); trong khoảng đó mở lại cùng sản phẩm không cần nguồn/param |

### Chặn quốc gia

1. Bật công tắc **Chặn quốc gia**
2. Tìm và tick các quốc gia cần chặn (chọn nhiều được)
3. Lưu thay đổi

Khách từ quốc gia đã chọn không vào được website; quản trị viên vẫn vào `/wp-admin` bình thường.

### Override từng sản phẩm

Trong trang sửa sản phẩm, metabox **Product Access**:

| Tùy chọn | Ý nghĩa |
|----------|---------|
| Theo danh mục | Theo cấu hình danh mục bảo vệ |
| Bắt buộc bảo vệ | Luôn bảo vệ, dù không thuộc danh mục |
| Luôn công khai | Không bảo vệ, dù thuộc danh mục |

---

## Cách hoạt động

| Tình huống | Kết quả |
|------------|---------|
| Sản phẩm không bảo vệ | Xem bình thường |
| Sản phẩm bảo vệ, vào từ Facebook (đúng nguồn) | Xem được + set cookie |
| Sản phẩm bảo vệ, mở link trực tiếp | 404 |
| Đã xem được, F5 cùng phiên | Vẫn xem được (cookie) |
| Quốc gia bị chặn | Toàn site frontend 403 |
| Admin / Shop Manager | Luôn xem được |
| Đã mua sản phẩm (đăng nhập) | Xem được trang sản phẩm đã mua |
| Giỏ / thanh toán sau khi đã add | Vẫn hoạt động bình thường |

---

## Gợi ý cấu hình nhanh

### Chỉ chặn mở link trực tiếp (ads Facebook)

1. Chọn danh mục bảo vệ
2. Thêm nguồn: `facebook.com`, `l.facebook.com`, `lm.facebook.com`, `m.facebook.com`, `instagram.com`
3. Để trống Param
4. Lưu

### Yêu cầu cả nguồn + param

1. Thêm nguồn như trên
2. Thêm param `fbid` (hoặc `fbclid`)
3. Lưu

### Chặn khách một số quốc gia

1. Bật **Chặn quốc gia**
2. Chọn các quốc gia cần chặn
3. Lưu

---

## Lưu ý

- Cần có **Referer** từ trình duyệt. Một số trình duyệt / in-app browser có thể làm mất Referer → khách hợp lệ đôi khi bị 404; nên thêm đủ subdomain Facebook/Instagram.
- Referer và param có thể bị giả bằng công cụ kỹ thuật. Plugin phù hợp chặn người dùng thường (PayPal, copy link), không thay firewall chuyên sâu.
- Nếu site dùng cache trang (Cloudflare, LiteSpeed, WP Rocket) khi bật chặn quốc gia, nên cấu hình vary cache theo quốc gia.
- Feed catalog (Facebook/Google Merchant) nếu đang export danh mục bảo vệ: cân nhắc tách feed riêng.

---

[Tải lại bản mới nhất (ZIP)](https://github.com/dutabi/protected-product-access/archive/refs/heads/main.zip)
