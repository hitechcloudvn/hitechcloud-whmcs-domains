<p align="center"><img src="docs/presentation/images/banner-vi.png" alt="HiTechCloud Tên miền cho WHMCS: Đăng ký, chuyển về, gia hạn tên miền .vn và quốc tế từ WHMCS"></p>

# HiTechCloud Tên miền cho WHMCS

[English](README.md) · **Tiếng Việt**

Module registrar WHMCS `hitechcloud` dành cho đại lý HiTechCloud. Module đăng ký, chuyển về, gia hạn và quản lý tên miền qua User API công khai của [my.hitechcloud.vn](https://my.hitechcloud.vn), trả từng đơn bằng số dư của bạn. Cần addon lõi [hitechcloud-whmcs-core](https://github.com/hitechcloudvn/hitechcloud-whmcs-core) từ bản 0.1.1; có thể dùng luôn token lưu trong addon.

**Showcase**: [tính năng, luồng xử lý, thành phần](docs/presentation/SHOWCASE.vi.md) · **Bài giới thiệu**: [PowerPoint](docs/presentation/hitechcloud-whmcs-domains-vi.pptx), [PDF](docs/presentation/hitechcloud-whmcs-domains-vi.pdf)

<p align="center"><img src="docs/presentation/images/features-vi.png" alt="Module registrar làm được gì: Đăng ký và chuyển về; Gia hạn và đồng bộ; Nameserver và DNS; Khoá và mã EPP; Ẩn thông tin chủ thể; Nhập giá TLD"></p>

## Cách hoạt động

<p align="center"><img src="docs/presentation/images/flow-vi.png" alt="Kiểm tra tên → Tạo liên hệ → Đặt tên miền → Trả bằng số dư"></p>

## Ánh xạ hàm

| Hàm WHMCS | Upstream |
|---|---|
| RegisterDomain | Kiểm tra còn trống, tạo contact chủ thể (`POST /contact`, kèm các trường Việt Nam cần cho .vn), `POST /domain/order` với mã TLD lấy từ `GET /domain/order`, trả hoá đơn bằng số dư. Chạy lại không đặt đơn thứ hai |
| TransferDomain | Như trên với `action=transfer` và mã EPP |
| RenewDomain | `POST /domain/{id}/renew`, trả bằng số dư |
| GetNameservers / SaveNameservers | `GET` / `PUT /domain/{id}/ns` |
| GetRegistrarLock / SaveRegistrarLock | `GET` / `PUT /domain/{id}/reglock` |
| GetEPPCode | `GET /domain/{id}/epp` (hiện mã, hoặc gửi về email chủ thể) |
| IDProtectToggle | `PUT /domain/{id}/idprotection`; từ chối với .vn (cơ quan quản lý không cho phép) |
| GetDNS / SaveDNS | `/domain/{id}/dns`: thêm / xoá bản ghi theo chênh lệch |
| Sync / TransferSync | Trạng thái và ngày hết hạn từ `GET /domain/{id}` |
| CheckAvailability | `POST /domain/lookup` từng TLD; kết quả không rõ được báo là không rõ, không báo là còn trống |
| GetTldPricing | Giá vốn TLD cho chức năng nhập TLD của WHMCS (đặt lợi nhuận trong WHMCS) |

User API không có, nên không làm (WHMCS hiển thị là không hỗ trợ): xoá tên miền, nameserver riêng
(glue record), sửa contact sau khi đăng ký.

## Cài đặt

1. Cài và cấu hình [hitechcloud-whmcs-core](https://github.com/hitechcloudvn/hitechcloud-whmcs-core).
2. Giải nén `hitechcloud-whmcs-domains-<version>.zip` vào thư mục gốc WHMCS (`modules/registrars/hitechcloud`).
3. System Settings → Domain Registrars → **HiTechCloud** → Activate. Để trống token để dùng token
   của addon; chọn `ote` khi thử.
4. System Settings → Domain Pricing → đồng bộ / nhập TLD từ HiTechCloud rồi đặt giá bán.

## Giấy phép

MIT, xem [LICENSE](LICENSE).

## Tài liệu dự án

[Giấy phép](LICENSE) · [Chính sách bảo mật](SECURITY.md) · [Đóng góp](CONTRIBUTING.md) · [Quy tắc ứng xử](CODE_OF_CONDUCT.md) · [Hỗ trợ](SUPPORT.md) · [Nhật ký thay đổi](CHANGELOG.md)
