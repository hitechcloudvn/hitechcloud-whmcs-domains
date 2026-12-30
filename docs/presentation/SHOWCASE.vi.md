<p align="center"><img src="images/banner-vi.png" alt="HiTechCloud Tên miền cho WHMCS"></p>

# Showcase: HiTechCloud Tên miền cho WHMCS

[English](SHOWCASE.md) · **Tiếng Việt** · [Về README](../../README.vi.md)

Đăng ký, chuyển về, gia hạn tên miền .vn và quốc tế từ WHMCS.

Tải về: [PowerPoint](hitechcloud-whmcs-domains-vi.pptx) · [PDF](hitechcloud-whmcs-domains-vi.pdf)

## Tên miền và hosting trên cùng hoá đơn WHMCS

| Trước đây | Với dự án này |
| --- | --- |
| Tên miền đã trả tiền phải đăng ký bằng tay ở nhà cung cấp | RegisterDomain kiểm tra, đặt đơn và trả tiền tên miền |
| Thanh toán lỗi dễ thành đặt trùng đơn đăng ký | Chạy lại chỉ trả đúng hoá đơn đó, không đặt đơn thứ hai |
| Giá vốn từng đuôi phải gõ tay vào WHMCS | GetTldPricing cấp giá cho mục nhập TLD của WHMCS; bạn cộng lợi nhuận |

## Module registrar làm được gì

<img src="images/features-vi.png" alt="Đăng ký và chuyển về; Gia hạn và đồng bộ; Nameserver và DNS; Khoá và mã EPP; Ẩn thông tin chủ thể; Nhập giá TLD">

## Một đơn .vn hoặc .com được xử lý ra sao

<img src="images/flow-vi.png" alt="Kiểm tra tên → Tạo liên hệ → Đặt tên miền → Trả bằng số dư">

## Tệp trong modules/registrars/hitechcloud

| Thành phần | Nhiệm vụ |
| --- | --- |
| hitechcloud.php | Các hàm registrar mà WHMCS gọi |
| lib/RegistrarModule.php | Cấu hình, ánh xạ liên hệ, đặt đơn, so sánh DNS và đồng bộ |
| whmcs.json | Mô tả module cho WHMCS |
| hitechcloud-whmcs-core | Addon bắt buộc: token, HTTP client dùng SDK PHP, nhật ký |

## Cài lên WHMCS

1. Cài và cấu hình hitechcloud-whmcs-core
2. Giải nén module vào thư mục gốc WHMCS
3. Kích hoạt HiTechCloud ở Domain Registrars, chọn ote để thử
4. Nhập TLD và đặt giá bán của bạn

```bash
unzip hitechcloud-whmcs-domains-<version>.zip \
  -d /path/to/whmcs

# System Settings > Domain Registrars
#   HiTechCloud > Activate, environment: ote
# System Settings > Domain Pricing
#   import TLDs from HiTechCloud
```

## Những gì User API chưa có

- **Không xoá được tên miền.** WHMCS báo thao tác không hỗ trợ; tên miền chỉ có thể tự hết hạn
- **Không có glue record.** Chưa hỗ trợ nameserver riêng (glue record)
- **Liên hệ không sửa sau đăng ký.** Module này không sửa được liên hệ sau khi đã đăng ký
- **Cần lõi từ 0.1.1.** Bản lõi cũ hơn trả về sai trạng thái khoá tên miền

## Xem trước bài giới thiệu

[<img src="images/deck-vi.png" alt="Xem trước bài giới thiệu">](hitechcloud-whmcs-domains-vi.pdf)
