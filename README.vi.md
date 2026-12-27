# HiTechCloud tên miền cho WHMCS

[English](README.md)

Module registrar WHMCS `hitechcloud`: đăng ký, chuyển về và quản lý tên miền qua User API công
khai của my.hitechcloud.vn. Cần addon lõi [hitechcloud-whmcs-core](https://github.com/hitechcloudvn/hitechcloud-whmcs-core).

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
