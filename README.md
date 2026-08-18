# Protected Product Access

Plugin WooCommerce: chỉ cho xem **chi tiết sản phẩm** khi request thỏa nguồn (domain Referer) và/hoặc param URL. Có thể **chặn cả website theo quốc gia** (cùng nguồn quốc gia với WooCommerce). Sản phẩm thuộc danh mục bảo vệ bị ẩn khỏi shop, search, related và sitemap.

## Cài đặt

1. Copy thư mục plugin vào `wp-content/plugins/protected-product-access/`.
2. Kích hoạt WooCommerce (nếu chưa).
3. Kích hoạt **Protected Product Access**.
4. Vào **WooCommerce → Product Access**.

## Cấu hình

- **Chặn quốc gia:** bật/tắt rồi chọn một hoặc nhiều quốc gia. Quốc gia lấy từ WooCommerce Geolocation (cùng `WC_Geolocation`, không MaxMind/API riêng). `/wp-admin` và `wp-login.php` không bị chặn.
- **Danh mục bảo vệ:** chọn category cần chặn chi tiết + ẩn khỏi list.
- **Nguồn:** domain (ví dụ `facebook.com`). Bấm chip mẫu để thêm, hoặc nhập tay. Nút `+` thêm dòng.
- **Param:** tùy chọn. Để trống nếu chỉ cần đúng nguồn. Ví dụ `fbid`. Từ 2 param trở lên chọn **Và** / **Hoặc**.
- **Cho phép xem lại:** bật thì hiện số ngày; tắt thì chỉ giữ quyền trong phiên trình duyệt.
- Từng sản phẩm: metabox **Product Access** — theo danh mục / bắt buộc bảo vệ / luôn công khai.

## Hành vi

- Quốc gia bị chặn → frontend + REST công khai trả 403. `/wp-admin` vẫn vào được.
- Đúng điều kiện → xem PDP, server set cookie HttpOnly.
- Sai điều kiện / mở URL trực tiếp → 404.
- List công khai không hiện sản phẩm bảo vệ.
- Giỏ hàng / thanh toán không bị ẩn nếu đã thêm sản phẩm sau khi xem được PDP.
- Quản trị viên WooCommerce luôn xem được.
