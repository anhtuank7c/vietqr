@php
    /** @var \Illuminate\Support\MessageBag $errors */
    $firstError = $errors->keys()[0] ?? null;
    $imageUrl = static fn (string $format, array $extra = []): string => route('vietqr.example.image', ['format' => $format] + $query + $extra);
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>VietQR cho Laravel: trang chạy thử</title>
    <style>
        :root {
            color-scheme: light dark;
            --page: light-dark(#f6f7f9, #14161a);
            --surface: light-dark(#ffffff, #1d2026);
            --text: light-dark(#1b1f24, #e8eaed);
            --muted: light-dark(#57606a, #a3abb5);
            --line: light-dark(#d8dce1, #343941);
            --control-border: light-dark(#767676, #8b929b);
            --accent: light-dark(#0b57d0, #8ab4f8);
            --on-accent: light-dark(#ffffff, #0b1b33);
            --danger: light-dark(#b3261e, #f2b8b5);
        }

        *, *::before, *::after { box-sizing: border-box; }

        body {
            margin: 0;
            font: 1rem/1.5 system-ui, sans-serif;
            background: var(--page);
            color: var(--text);
        }

        main { max-inline-size: 64rem; margin-inline: auto; padding: 1.5rem 1rem 3rem; }
        h1 { font-size: 1.75rem; line-height: 1.2; margin-block: 0 0.5rem; }
        h2 { font-size: 1.25rem; margin-block: 0 1rem; }
        h3 { font-size: 1rem; margin-block: 1.5rem 0.5rem; }
        p { margin-block: 0 1rem; }
        a { color: var(--accent); }
        .muted { color: var(--muted); }

        /* Two columns when there is room for both, one otherwise. */
        .layout {
            display: grid;
            gap: 1.5rem;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr));
            align-items: start;
            margin-block-start: 1.5rem;
        }

        .card {
            min-inline-size: 0;
            padding: 1.25rem;
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 0.75rem;
        }

        .field { display: flex; flex-direction: column; gap: 0.25rem; margin-block-end: 1.25rem; }
        label { font-weight: 600; }
        .hint, .error { margin: 0; font-size: 0.875rem; }
        .hint { color: var(--muted); }
        .error { color: var(--danger); font-weight: 600; }

        input, select, button {
            inline-size: 100%;
            min-block-size: 48px;
            padding: 0.625rem 0.75rem;
            font: inherit;
            font-size: max(1rem, 1em);
            color: var(--text);
            background: var(--surface);
            border: 1px solid var(--control-border);
            border-radius: 0.5rem;
        }

        input:user-invalid, select:user-invalid, [aria-invalid="true"] { border: 2px solid var(--danger); }

        button {
            font-weight: 600;
            color: var(--on-accent);
            background: var(--accent);
            border-color: transparent;
            cursor: pointer;
        }

        :focus-visible { outline: 3px solid var(--accent); outline-offset: 2px; }

        .alert {
            margin-block-end: 1.25rem;
            padding: 0.75rem 1rem;
            border: 2px solid var(--danger);
            border-radius: 0.5rem;
        }

        /* A QR code is always dark on light, whatever the page theme. */
        .qr {
            inline-size: fit-content;
            max-inline-size: 100%;
            padding: 0.75rem;
            background: #ffffff;
            border: 1px solid var(--line);
            border-radius: 0.5rem;
        }

        .qr svg, .qr img { display: block; max-inline-size: 100%; block-size: auto; }
        .after-qr { margin-block-start: 0.75rem; }

        .downloads { display: flex; flex-wrap: wrap; gap: 0.25rem 1.25rem; padding: 0; margin-block: 0.75rem 0; list-style: none; }
        .downloads a { display: inline-block; padding-block: 0.75rem; font-weight: 600; }

        pre {
            margin: 0;
            padding: 0.75rem;
            overflow-x: auto;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            font-size: 0.875rem;
            background: var(--page);
            border: 1px solid var(--line);
            border-radius: 0.5rem;
        }
    </style>
</head>
<body>
<main>
    <header>
        <h1>VietQR cho Laravel</h1>
        <p class="muted">
            Trang chạy thử của package <code>anhtuank7c/vietqr</code>. Mã QR được tạo ngay trên máy này, không gọi API bên ngoài.
        </p>
    </header>

    <div class="layout">
        <section class="card" aria-labelledby="form-title">
            <h2 id="form-title">Thông tin chuyển khoản</h2>

            @if ($errors->isNotEmpty())
                <p class="alert" role="alert">Chưa tạo được mã QR. Hãy sửa ô được đánh dấu bên dưới.</p>
            @endif

            <form action="{{ route('vietqr.example') }}" method="GET" aria-labelledby="form-title">
                <div class="field">
                    <label for="bank">Ngân hàng nhận <span aria-hidden="true">*</span></label>
                    <select id="bank" name="bank" required
                            @if ($errors->has('bank')) aria-invalid="true" aria-describedby="bank-error" @endif
                            @if ($firstError === 'bank') autofocus @endif>
                        <option value="">Chọn ngân hàng</option>
                        @foreach ($banks as $bank)
                            <option value="{{ $bank->bin }}" @selected($input['bank'] === $bank->bin)>{{ $bank->shortName }} ({{ $bank->bin }})</option>
                        @endforeach
                    </select>
                    @if ($errors->has('bank'))
                        <p class="error" id="bank-error">Lỗi: {{ $errors->first('bank') }}</p>
                    @endif
                </div>

                <div class="field">
                    <label for="account">Số tài khoản <span aria-hidden="true">*</span></label>
                    <input type="text" id="account" name="account" value="{{ $input['account'] }}" required
                           pattern="[A-Za-z0-9]{3,25}" maxlength="25"
                           autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false"
                           aria-describedby="account-hint @if ($errors->has('account')) account-error @endif"
                           @if ($errors->has('account')) aria-invalid="true" @endif
                           @if ($firstError === 'account') autofocus @endif>
                    <p class="hint" id="account-hint">3 đến 25 chữ cái hoặc chữ số.</p>
                    @if ($errors->has('account'))
                        <p class="error" id="account-error">Lỗi: {{ $errors->first('account') }}</p>
                    @endif
                </div>

                <div class="field">
                    <label for="amount">Số tiền (đồng)</label>
                    <input type="text" id="amount" name="amount" value="{{ $input['amount'] }}"
                           pattern="[0-9]{1,13}" maxlength="13" inputmode="numeric" autocomplete="off"
                           aria-describedby="amount-hint @if ($errors->has('amount')) amount-error @endif"
                           @if ($errors->has('amount')) aria-invalid="true" @endif
                           @if ($firstError === 'amount') autofocus @endif>
                    <p class="hint" id="amount-hint">Chỉ gồm chữ số. Để trống nếu muốn người chuyển tự nhập.</p>
                    @if ($errors->has('amount'))
                        <p class="error" id="amount-error">Lỗi: {{ $errors->first('amount') }}</p>
                    @endif
                </div>

                <div class="field">
                    <label for="memo">Nội dung chuyển khoản</label>
                    <input type="text" id="memo" name="memo" value="{{ $input['memo'] }}" maxlength="255" autocomplete="off"
                           aria-describedby="memo-hint @if ($errors->has('memo')) memo-error @endif"
                           @if ($errors->has('memo')) aria-invalid="true" @endif
                           @if ($firstError === 'memo') autofocus @endif>
                    <p class="hint" id="memo-hint">Dấu tiếng Việt và ký tự đặc biệt được bỏ khi tạo mã. Tối đa 50 ký tự sau khi bỏ.</p>
                    @if ($errors->has('memo'))
                        <p class="error" id="memo-error">Lỗi: {{ $errors->first('memo') }}</p>
                    @endif
                </div>

                <div class="field">
                    <label for="name">Tên chủ tài khoản</label>
                    <input type="text" id="name" name="name" value="{{ $input['name'] }}" maxlength="255" autocomplete="off"
                           aria-describedby="name-hint @if ($errors->has('name')) name-error @endif"
                           @if ($errors->has('name')) aria-invalid="true" @endif
                           @if ($firstError === 'name') autofocus @endif>
                    <p class="hint" id="name-hint">Chỉ dùng cho ảnh Quick Link; mã QR không chứa tên.</p>
                    @if ($errors->has('name'))
                        <p class="error" id="name-error">Lỗi: {{ $errors->first('name') }}</p>
                    @endif
                </div>

                <button type="submit">Tạo mã QR</button>
            </form>
        </section>

        <section class="card" aria-labelledby="result-title">
            <h2 id="result-title">Mã QR</h2>

            @if ($qr === null)
                <p class="muted">Chưa có mã QR. Sửa thông tin chuyển khoản rồi bấm “Tạo mã QR”.</p>
            @else
                {{-- A QrCode is Htmlable: echoing it draws inline SVG. --}}
                <div class="qr">{{ $qr->size(280) }}</div>

                <ul class="downloads">
                    <li><a href="{{ $imageUrl('png', ['download' => 1]) }}">Tải PNG</a></li>
                    <li><a href="{{ $imageUrl('svg', ['download' => 1]) }}">Tải SVG</a></li>
                    @if ($jpg)
                        <li><a href="{{ $imageUrl('jpg', ['download' => 1]) }}">Tải JPG</a></li>
                    @endif
                </ul>
                @unless ($jpg)
                    <p class="hint">Không có JPG vì PHP ở đây thiếu extension GD.</p>
                @endunless

                <h3>Chuỗi payload</h3>
                <pre><code>{{ $qr->payload() }}</code></pre>

                <h3>Code PHP tạo mã này</h3>
                <pre><code>use anhtuank7c\VietQR\Facades\VietQr;

$qr = VietQr::make({{ var_export($input['bank'], true) }}, {{ var_export($input['account'], true) }})
@if ($input['amount'] !== '')
    ->amount({{ var_export($input['amount'], true) }})
@endif
@if ($input['memo'] !== '')
    ->memo({{ var_export($input['memo'], true) }})
@endif
    ->generate();

$qr->payload();   // chuỗi payload
$qr->svg();       // hoặc png(), jpg(), dataUri()
return $qr;       // trả ảnh thẳng từ route</code></pre>

                <h3>Blade component</h3>
                <div class="qr">
                    <x-vietqr :bank="$input['bank']" :account="$input['account']" :amount="$input['amount']"
                              :memo="$input['memo'] !== '' ? $input['memo'] : null" :size="120" format="png" alt="Mã VietQR vẽ bằng Blade component" />
                </div>
                <pre class="after-qr"><code>&lt;x-vietqr bank="{{ $input['bank'] }}" account="{{ $input['account'] }}" :size="120" format="png" /&gt;</code></pre>

                <h3>Quick Link</h3>
                <p class="hint">
                    Link ảnh theo mẫu của img.vietqr.io. Package chỉ dựng URL; khi mở link, thông tin chuyển khoản được gửi đến img.vietqr.io.
                </p>
                <pre><code><a href="{{ $quickLink }}" rel="noopener noreferrer">{{ $quickLink }}</a></code></pre>
            @endif
        </section>
    </div>
</main>
</body>
</html>
