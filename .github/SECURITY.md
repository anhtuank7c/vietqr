# Chính sách bảo mật

*English version below.*

## Phiên bản được hỗ trợ

Bản vá bảo mật được phát hành cho bản mới nhất của nhánh `1.x`.

| Phiên bản | Được hỗ trợ |
| --- | --- |
| 1.x | Có |

## Báo cáo lỗ hổng

Xin **đừng** mở issue công khai cho lỗ hổng bảo mật.

Hãy báo cáo riêng qua GitHub: vào tab [Security](https://github.com/anhtuank7c/vietqr/security) của repo và chọn **Report a vulnerability**, hoặc mở thẳng [form báo cáo](https://github.com/anhtuank7c/vietqr/security/advisories/new). Chỉ người bảo trì đọc được nội dung báo cáo.

Báo cáo nên có:

- phiên bản package, PHP và Laravel đang dùng;
- các bước tái hiện hoặc đoạn code minh họa;
- ảnh hưởng bạn thấy được, ví dụ payload bị chèn thêm trường, mã QR chuyển tiền sai tài khoản hoặc sai số tiền, hay đầu ra SVG/HTML chứa nội dung không được escape.

Báo cáo thường được phản hồi trong vòng một tuần. Khi lỗ hổng được xác nhận, bản vá sẽ được phát hành kèm một security advisory trên GitHub, và người báo cáo được ghi nhận nếu muốn.

## Phạm vi

Thuộc phạm vi: code trong `src/`, `config/` và `resources/` của package này.

Không thuộc phạm vi: lỗ hổng của Laravel hoặc của các dịch vụ `api.vietqr.io` và `img.vietqr.io` (hãy báo cho bên vận hành các dịch vụ đó), và trang demo trong `example/`, vốn chỉ để chạy thử trên máy cá nhân.

---

# Security Policy

## Supported versions

Security fixes are released for the latest version of the `1.x` line.

| Version | Supported |
| --- | --- |
| 1.x | Yes |

## Reporting a vulnerability

Please do **not** open a public issue for a security vulnerability.

Report it privately through GitHub: open the repository's [Security](https://github.com/anhtuank7c/vietqr/security) tab and choose **Report a vulnerability**, or go straight to the [report form](https://github.com/anhtuank7c/vietqr/security/advisories/new). Only the maintainer can read the report.

A useful report includes:

- the versions of the package, PHP and Laravel in use;
- steps to reproduce, or a short piece of code that shows the problem;
- the impact you observed, for example an extra field injected into the payload, a QR code that pays the wrong account or amount, or SVG/HTML output that carries unescaped content.

Reports usually get a reply within a week. Once a vulnerability is confirmed, a fixed version is released together with a GitHub security advisory, and the reporter is credited if they wish.

## Scope

In scope: the code in `src/`, `config/` and `resources/` of this package.

Out of scope: vulnerabilities in Laravel or in the `api.vietqr.io` and `img.vietqr.io` services (please report those to their operators), and the demo in `example/`, which is only meant to be run on a developer's own machine.
