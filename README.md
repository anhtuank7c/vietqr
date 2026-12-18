# Laravel VietQR

[![tests](https://github.com/anhtuank7c/vietqr/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/anhtuank7c/vietqr/actions/workflows/tests.yml)
[![Phiên bản](https://img.shields.io/packagist/v/anhtuank7c/vietqr.svg?label=version)](https://packagist.org/packages/anhtuank7c/vietqr)
[![Lượt tải](https://img.shields.io/packagist/dt/anhtuank7c/vietqr.svg?label=downloads)](https://packagist.org/packages/anhtuank7c/vietqr/stats)
[![Issues](https://img.shields.io/github/issues/anhtuank7c/vietqr.svg?label=issues)](https://github.com/anhtuank7c/vietqr/issues)

Tạo mã **VietQR (NAPAS 247)** ngay trong ứng dụng Laravel, không gọi API bên ngoài: chuỗi payload EMVCo, ảnh QR dạng SVG / PNG / JPG, tra cứu ngân hàng và link ảnh Quick Link của img.vietqr.io.

Package này **dựa trên [vietqr/vietqr-node](https://github.com/vietqr/vietqr-node)** (thư viện VietQR cho Node.js của Casso, giấy phép MIT): đây là bản chuyển sang PHP/Laravel của vietqr-node 1.2.0. Với cùng một nội dung, mã QR sinh ra giống bản Node từng module.

```php
use anhtuank7c\VietQR\Facades\VietQr;

$qr = VietQr::make('Vietcombank', '0011002299881')
    ->amount(150000)
    ->memo('Thanh toán đơn DH1024')
    ->generate();

$qr->payload();   // 00020101021238570010A000000727...
$qr->svg();       // <svg ...>
$qr->png();       // dữ liệu PNG
$qr->dataUri();   // data:image/svg+xml;base64,...
```

## Mục lục

- [Chạy thử ngay](#chạy-thử-ngay)
- [Yêu cầu](#yêu-cầu)
- [Cài đặt](#cài-đặt)
- [Cấu hình](#cấu-hình)
- [Sử dụng](#sử-dụng)
- [Dữ liệu đầu vào và lỗi](#dữ-liệu-đầu-vào-và-lỗi)
- [Danh sách ngân hàng](#danh-sách-ngân-hàng)
- [Bảo mật](#bảo-mật)
- [Hiệu năng](#hiệu-năng)
- [Khác biệt so với vietqr-node](#khác-biệt-so-với-vietqr-node)
- [Chạy test](#chạy-test)
- [Giấy phép](#giấy-phép)

## Chạy thử ngay

Repo có sẵn một trang demo trong [`example/`](example): form nhập thông tin chuyển khoản, mã QR, chuỗi payload, link tải ảnh và đoạn code tương ứng. Clone về rồi chọn một trong hai cách.

**Có Docker** (không cần cài PHP hay Composer):

```bash
git clone https://github.com/anhtuank7c/vietqr.git
cd vietqr
docker compose up
```

**Có PHP 8.2 trở lên và Composer:**

```bash
git clone https://github.com/anhtuank7c/vietqr.git
cd vietqr
composer install
composer serve
```

Sau đó mở <http://localhost:8000>. Lần chạy đầu chậm hơn vì phải tải các gói phụ thuộc.

![Trang demo](example/screenshot.png)

Trang demo là một ứng dụng Laravel thật, dựng bằng [Orchestra Testbench](https://packages.tools/testbench) nên không cần tạo project riêng. Code của nó cũng là ví dụ tích hợp:

- [`example/src/DemoController.php`](example/src/DemoController.php): nhận dữ liệu từ người dùng, đổi `InvalidTransferException` thành lỗi của từng ô, trả ảnh QR từ route.
- [`example/resources/views/demo.blade.php`](example/resources/views/demo.blade.php): vẽ mã bằng `{{ $qr }}` và `<x-vietqr>`.

Cách chạy bằng Docker dùng image `composer:2`, không có extension GD, nên trang demo ở đó không có nút tải JPG.

Nếu `docker compose up` dừng với lỗi `SSL certificate ... unable to get local issuer certificate` thì máy bạn có phần mềm diệt virus hoặc proxy công ty giải mã HTTPS, và Composer trong container không tin chứng chỉ của nó. Xuất chứng chỉ gốc (root CA) của phần mềm đó ra file `.local/root-ca.crt`, rồi tạo `compose.override.yaml` cạnh `compose.yaml`:

```yaml
services:
  demo:
    volumes:
      - ./.local/root-ca.crt:/extra-ca.crt:ro
    environment:
      COMPOSER_CAFILE: /extra-ca.crt
      SSL_CERT_FILE: /extra-ca.crt
```

Docker Compose tự nạp file này; cả hai đường dẫn đều đã nằm trong `.gitignore`.

## Yêu cầu

- PHP 8.1 trở lên
- Laravel 10, 11, 12 hoặc 13
- SVG và PNG không cần extension nào. JPG cần `ext-gd`. Có `ext-zlib` thì file PNG nhỏ hơn.

## Cài đặt

Cài từ [Packagist](https://packagist.org/packages/anhtuank7c/vietqr):

```bash
composer require anhtuank7c/vietqr
```

Service provider và facade `VietQr` được Laravel tự nhận. Xuất file cấu hình nếu cần chỉnh:

```bash
php artisan vendor:publish --tag=vietqr-config
```

## Cấu hình

Khai báo tài khoản nhận tiền một lần trong `.env`, sau đó không cần truyền lại ở mỗi lần tạo mã:

```dotenv
VIETQR_BANK=VCB
VIETQR_ACCOUNT_NUMBER=0011002299881
VIETQR_ACCOUNT_NAME="NGUYEN VAN A"
```

`VIETQR_BANK` nhận mã BIN 6 số, mã ngân hàng hoặc tên viết tắt: `970436`, `VCB`, `Vietcombank`.

Các mục chính trong `config/vietqr.php`:

| Khóa | Mặc định | Ý nghĩa |
| --- | --- | --- |
| `account.bank`, `account.number`, `account.name` | từ `.env` | Tài khoản nhận mặc định |
| `memo_max_length` | `50` | Độ dài tối đa của nội dung chuyển khoản (tối đa 95) |
| `qr.format` | `svg` | Định dạng ảnh mặc định: `svg`, `png`, `jpg` |
| `qr.size` | `480` | Kích thước ảnh (px), từ 64 đến 2048 |
| `qr.margin` | `4` | Vùng trắng quanh mã, tính bằng module, từ 0 đến 16 |
| `qr.error_correction` | `M` | Mức sửa lỗi: `L`, `M`, `Q`, `H` |
| `banks.source` | `snapshot` | `snapshot`: danh sách kèm package. `api`: lấy từ api.vietqr.io và cache |
| `quick_link.template` | `compact2` | Mẫu ảnh Quick Link mặc định |

## Sử dụng

### Tạo mã

```php
use anhtuank7c\VietQR\Facades\VietQr;

// Dùng tài khoản mặc định trong cấu hình
$qr = VietQr::make()->amount(150000)->memo('DH1024')->generate();

// Hoặc chỉ định tài khoản
$qr = VietQr::make('970415', '113366668888')
    ->accountName('QUY VAC XIN PHONG CHONG COVID')
    ->amount(79000)
    ->memo('Ung Ho Quy Vac Xin')
    ->generate();

// Chỉ cần chuỗi payload (để tự vẽ QR ở nơi khác)
$payload = VietQr::make()->amount(150000)->payload();
```

Không gọi `amount()`, hoặc truyền `null` / `0`, thì người chuyển tự nhập số tiền.

`make()` trả về một builder có `when()` / `unless()` như các builder khác của Laravel:

```php
VietQr::make()
    ->when($order->total > 0, fn ($transfer) => $transfer->amount($order->total))
    ->memo($order->code)
    ->generate();
```

### Xuất ảnh

```php
$qr->svg();                  // chuỗi SVG
$qr->png();                  // nhị phân PNG
$qr->jpg();                  // nhị phân JPEG (cần ext-gd)
$qr->render('png');          // theo tên định dạng
$qr->dataUri('png');         // data:image/png;base64,...

$qr->size(300)->png();       // đổi kích thước
$qr->margin(2)->svg();       // đổi vùng trắng
$qr->format('png');          // đổi định dạng mặc định của mã
```

`size()`, `margin()`, `format()` trả về bản sao, mã gốc không đổi. Ma trận QR chỉ được tính một lần và dùng chung cho mọi định dạng.

Với PNG và JPG, mỗi module chiếm một số nguyên pixel nên kích thước thật là giá trị gần `size` nhất thỏa điều đó (ví dụ yêu cầu 300 có thể ra 285). SVG có đúng kích thước yêu cầu.

Lưu file:

```php
Storage::disk('public')->put("qr/{$order->id}.png", $qr->png());
```

### Trả về từ route

Đối tượng mã QR là một `Responsable`: trả thẳng nó từ route hoặc controller.

```php
Route::get('/orders/{order}/qr', function (Order $order) {
    return VietQr::make()->amount($order->total)->memo($order->code)->generate()->format('png');
})->middleware(['auth', 'cache.headers:private;max_age=300;etag']);
```

Response có `Content-Type` đúng định dạng và `X-Content-Type-Options: nosniff`. Package không tự đặt header cache; dùng middleware `cache.headers` của Laravel như trên nếu muốn trình duyệt lưu lại.

### Trong Blade

Component `<x-vietqr>` vẽ thẻ `<img>` với ảnh nhúng dạng data URI:

```blade
{{-- Tài khoản mặc định trong cấu hình --}}
<x-vietqr :amount="$order->total" :memo="$order->code" class="mx-auto" />

{{-- Chỉ định đầy đủ --}}
<x-vietqr bank="VCB" account="0011002299881" :amount="150000" memo="DH1024"
          :size="240" format="png" alt="Quét để thanh toán" />
```

Hoặc in thẳng một mã đã tạo, kết quả là SVG nhúng trong trang:

```blade
{{ $qr }}
```

Trang dùng Content-Security-Policy với `img-src` không cho phép `data:` thì chọn cách `{{ $qr }}`, hoặc trỏ `<img src>` tới một route trả ảnh.

### Quick Link (ảnh theo mẫu của img.vietqr.io)

Ảnh có logo ngân hàng, tên chủ tài khoản, số tiền do dịch vụ img.vietqr.io vẽ. Package chỉ dựng URL, không gửi request:

```php
use anhtuank7c\VietQR\Template;

VietQr::make()->amount(150000)->memo('DH1024')->quickLink();
// https://img.vietqr.io/image/970436-0011002299881-compact2.png?amount=150000&addInfo=DH1024&accountName=NGUYEN%20VAN%20A

VietQr::make()->quickLink(Template::Print, 'jpg');
VietQr::templates();   // các mẫu có sẵn: compact2, compact, qr_only, print, loax
```

Hai điều cần biết:

- Ai tải ảnh từ link này thì số tài khoản, số tiền và nội dung được gửi tới img.vietqr.io. Nếu không muốn vậy, dùng ảnh tạo tại chỗ (`generate()`).
- img.vietqr.io luôn trả SVG, kể cả khi link kết thúc bằng `.png` hay `.jpg`. Nơi cần ảnh raster thật (email, một số ứng dụng chat) thì dùng `$qr->png()`.

### Ngân hàng

```php
VietQr::banks();                    // list<anhtuank7c\VietQR\Banks\Bank>
VietQr::findBank('vietcombank');    // Bank hoặc null; tìm theo BIN, mã, tên viết tắt
VietQr::findBank('VCB')?->bin;      // "970436"
```

## Dữ liệu đầu vào và lỗi

Dữ liệu được chuẩn hóa giống api.vietqr.io trước khi đưa vào mã:

| Trường | Quy tắc |
| --- | --- |
| Ngân hàng | BIN 6 số, hoặc mã / tên viết tắt có trong danh sách. BIN 6 số không cần có trong danh sách |
| Số tài khoản | 3 đến 25 chữ cái hoặc chữ số |
| Số tiền | Số nguyên đồng, tối đa 13 chữ số. Không nhận số âm, số thập phân, dấu phân cách |
| Nội dung | Bỏ dấu tiếng Việt, chỉ giữ chữ cái, chữ số và khoảng trắng. Dài hơn giới hạn thì báo lỗi, không tự cắt |
| Tên chủ tài khoản | Bỏ dấu, viết hoa, tối đa 50 ký tự. Chỉ dùng cho Quick Link, không nằm trong payload |

Nội dung quá dài bị từ chối thay vì cắt bớt, vì cắt có thể làm mất mã đơn hàng dùng để đối soát.

Dữ liệu không hợp lệ ném `anhtuank7c\VietQR\Exceptions\InvalidTransferException`, thuộc tính `field` cho biết trường nào sai (`bank`, `account`, `amount`, `memo`, `accountName`, `template`). Thông báo lỗi không lặp lại giá trị bị từ chối. Khi dữ liệu đến từ người dùng, hãy validate trước hoặc chuyển lỗi thành lỗi validate:

```php
use anhtuank7c\VietQR\Exceptions\InvalidTransferException;
use Illuminate\Validation\ValidationException;

try {
    $qr = VietQr::make($request->input('bank'), $request->input('account'))
        ->amount($request->input('amount'))
        ->memo($request->input('memo'))
        ->generate();
} catch (InvalidTransferException $e) {
    throw ValidationException::withMessages([$e->field => $e->getMessage()]);
}
```

Mọi exception của package đều implement `anhtuank7c\VietQR\Exceptions\VietQrException`.

## Danh sách ngân hàng

Mặc định (`banks.source = snapshot`) package dùng danh sách đi kèm, chụp từ `https://api.vietqr.io/v2/banks` ngày 2026-12-18. Không có request nào ra ngoài.

Muốn dùng danh sách mới nhất, đặt `VIETQR_BANKS_SOURCE=api`. Khi đó:

- Danh sách được lấy từ API và lưu cache trong `banks.cache.ttl` giây (mặc định 1 ngày).
- Lấy thất bại (lỗi mạng, quá 2 giây, dữ liệu sai dạng) thì dùng danh sách đi kèm và ghi một cảnh báo vào log; lần thử lại tiếp theo cách `banks.cache.retry_after` giây (mặc định 5 phút), nên sự cố ở API không làm chậm từng request.
- Nên chạy lệnh đồng bộ theo lịch, dày hơn `ttl`, để request của người dùng không bao giờ phải gọi API:

```php
// routes/console.php (Laravel 11+) hoặc app/Console/Kernel.php
Schedule::command('vietqr:banks-sync')->twiceDaily();
```

Chế độ `api` dùng HTTP client của Laravel, cần `guzzlehttp/guzzle` (ứng dụng Laravel đã có sẵn).

Muốn dùng nguồn khác, bind `anhtuank7c\VietQR\Contracts\BankRepository` trong service provider của ứng dụng.

## Bảo mật

Phát hiện lỗ hổng? Xin đừng mở issue công khai; hãy báo riêng theo [chính sách bảo mật](.github/SECURITY.md).

- **Không chèn được trường vào payload.** Mỗi trường EMVCo có độ dài 2 chữ số; giá trị dài quá 99 ký tự hoặc chứa ký tự ngoài ASCII in được sẽ bị từ chối chứ không được mã hóa, nên nội dung chuyển khoản không thể làm lệch cấu trúc để sửa số tiền hay tài khoản.
- **Kiểm tra chặt đầu vào.** Regex neo bằng `\A...\z` (không chấp nhận ký tự xuống dòng ở cuối), số tiền chỉ gồm chữ số, chuỗi UTF-8 hỏng bị loại bỏ thay vì gây lỗi.
- **Markup chỉ gồm số do package tính ra.** SVG không chứa dữ liệu người dùng; component Blade escape mọi thuộc tính.
- **Giới hạn tài nguyên.** Kích thước ảnh và vùng trắng bị kẹp trong khoảng cho phép, nên tham số lấy từ query string không thể buộc server tạo ảnh khổng lồ.
- **Mặc định không có kết nối ra ngoài.** Chế độ `api` chỉ gọi URL trong cấu hình, bắt buộc `https`, có timeout, chỉ theo redirect `https`, giới hạn dung lượng tải về.
- **Dữ liệu từ API và từ cache được coi là không tin cậy.** Từng ngân hàng được kiểm tra lại (BIN 6 số, mã hợp lệ, logo chỉ nhận URL `https`), mục sai bị bỏ. Cache chỉ lưu mảng thuần, không lưu object.
- **Response ảnh** có `X-Content-Type-Options: nosniff`; SVG có thêm `Content-Security-Policy` dạng sandbox.
- **Không phụ thuộc thư viện bên thứ ba** ngoài các thành phần `illuminate/*` của chính Laravel.

Mã QR chứa số tài khoản và số tiền. Route trả ảnh cho từng đơn hàng nên có kiểm tra quyền như mọi dữ liệu đơn hàng khác.

## Hiệu năng

Đo trên PHP 8.3 (CLI, không OPcache) với một mã có số tiền và nội dung (QR version 8, 49×49 module):

| Bước | Thời gian |
| --- | --- |
| Dựng payload | khoảng 0,02 ms |
| Mã hóa QR (chọn mask tốt nhất trong 8 mask) | khoảng 1 ms |
| Xuất SVG | khoảng 0,15 ms |
| Xuất PNG 480 px | khoảng 0,4 ms |

Những điểm giúp đạt được mức này:

- Toàn bộ ma trận nằm trong chuỗi; việc áp mask và chấm điểm mask dùng phép XOR / AND / OR trên cả chuỗi thay cho vòng lặp PHP qua từng module.
- PNG 1 bit được ghép theo từng hàng module rồi lặp lại bằng filter "Up", nên chi phí phụ thuộc số module chứ không phụ thuộc số pixel; file PNG 480 px nặng khoảng 1 kB.
- Danh sách ngân hàng là file PHP trả về mảng, OPcache giữ sẵn trong bộ nhớ dùng chung. Khi truyền BIN 6 số, danh sách không được nạp.
- Service là binding `scoped`, khởi tạo khi dùng tới; an toàn với Octane và queue worker.

## Khác biệt so với vietqr-node

| vietqr-node | Package này |
| --- | --- |
| `genQRCodeBase64()` trả object `{ code, desc, data }` | `generate()` trả đối tượng `QrCode`; lỗi là exception |
| `accountName` bắt buộc, tối thiểu 5 ký tự, bị bỏ chữ số | Không bắt buộc, giữ chữ số, tối đa 50 ký tự |
| `memo` không giới hạn độ dài | Giới hạn theo cấu hình (mặc định 50), quá dài thì báo lỗi |
| `getBanks()` gọi API ở mỗi lần | Mặc định dùng danh sách đi kèm; chế độ `api` có cache |
| Quick Link giữ nguyên `bank` và `memo` người dùng nhập | Dùng BIN và nội dung đã chuẩn hóa, giống với mã tạo tại chỗ |
| Định dạng ảnh mặc định `png` | Mặc định `svg` (đổi ở `qr.format`) |
| `createPaymentGateway()`, `clientID`, `apiKey` | Không có: dịch vụ đã ngừng, khóa API không còn cần |

## Chạy test

```bash
composer install
composer test
```

Bộ test gồm các payload lấy từ ảnh thật của api.vietqr.io / img.vietqr.io và 170 mã QR mẫu sinh bởi bộ mã hóa của vietqr-node (version 1 đến 40, đủ 4 mức sửa lỗi và 8 mask).

Mỗi lần đẩy code lên nhánh `main` hoặc mở pull request, [GitHub Actions](https://github.com/anhtuank7c/vietqr/actions/workflows/tests.yml) chạy các bước trong [`.github/workflows/tests.yml`](.github/workflows/tests.yml): kiểm tra `composer.json`, kiểm tra cú pháp mọi file PHP, rồi chạy bộ test (gồm cả test cho trang demo) trên PHP 8.1 + Laravel 10, PHP 8.2 + Laravel 11 và 12, PHP 8.3 và 8.4 + Laravel 13.

## Giấy phép

[MIT](LICENSE) © Tuan Nguyen.

Package này dựa trên [vietqr/vietqr-node](https://github.com/vietqr/vietqr-node) của Casso (MIT): thuật toán payload, định dạng Quick Link và các bộ dữ liệu kiểm thử lấy từ repo đó. Bộ mã hóa QR trong `src/Qr/Encoder.php` chuyển từ [QR Code generator library](https://www.nayuki.io/page/qr-code-generator-library) của Project Nayuki (MIT), là thư viện mà vietqr-node dùng. Danh sách ngân hàng lấy từ `api.vietqr.io`.
