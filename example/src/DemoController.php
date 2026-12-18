<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Example;

use anhtuank7c\VietQR\Banks\Bank;
use anhtuank7c\VietQR\Exceptions\InvalidTransferException;
use anhtuank7c\VietQR\Exceptions\UnsupportedFormatException;
use anhtuank7c\VietQR\Facades\VietQr;
use anhtuank7c\VietQR\PendingTransfer;
use anhtuank7c\VietQR\Rendering\JpegRenderer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * The demo page and the image route behind it.
 *
 * It shows the pattern to follow with input from users: check the shape of the request first,
 * then let the package validate the transfer and turn its exception into a field error.
 */
final class DemoController
{
    /** What the page shows before anything is submitted. */
    private const SAMPLE = [
        'bank' => '970436',
        'account' => '0011002299881',
        'amount' => '150000',
        'memo' => 'Thanh toán đơn DH1024',
        'name' => 'NGUYEN VAN A',
    ];

    private const RULES = [
        'bank' => 'required|string|max:64',
        'account' => 'required|string|max:64',
        'amount' => 'nullable|string|max:32',
        'memo' => 'nullable|string|max:255',
        'name' => 'nullable|string|max:255',
    ];

    private const MESSAGES = [
        'bank.required' => 'Hãy chọn ngân hàng.',
        'account.required' => 'Hãy nhập số tài khoản.',
        'max' => 'Giá trị quá dài.',
    ];

    /** InvalidTransferException::$field => [form field, message shown to the user]. */
    private const PROBLEMS = [
        'bank' => ['bank', 'Ngân hàng không hợp lệ.'],
        'account' => ['account', 'Số tài khoản phải gồm 3 đến 25 chữ cái hoặc chữ số.'],
        'amount' => ['amount', 'Số tiền phải là số nguyên, tối đa 13 chữ số.'],
        'memo' => ['memo', 'Nội dung quá dài: tối đa :memo ký tự sau khi bỏ dấu và ký tự đặc biệt.'],
        'accountName' => ['name', 'Tên chủ tài khoản quá dài: tối đa 50 ký tự.'],
    ];

    public function show(Request $request): View
    {
        $input = $request->query->count() === 0 ? self::SAMPLE : $this->input($request);
        [$pending, $errors] = $this->transfer($input);

        return view('vietqr-example::demo', [
            'banks' => array_filter(VietQr::banks(), static fn (Bank $bank): bool => $bank->transferSupported),
            'input' => $input,
            'errors' => $errors,
            'qr' => $pending?->generate(),
            'quickLink' => $pending?->quickLink(),
            // The same transfer, as the query string of the image route.
            'query' => array_filter($input, static fn (string $value): bool => $value !== ''),
            'jpg' => JpegRenderer::isAvailable(),
        ]);
    }

    /**
     * The QR code as an image: /qr.png?bank=970436&account=0011002299881&amount=150000
     */
    public function image(Request $request, string $format): Response
    {
        [$pending, $errors] = $this->transfer($this->input($request));

        if ($pending === null) {
            return response($errors->first(), 422, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        try {
            // A QrCode can be returned from a route as it is; toResponse() is called here only
            // to add the download header. Sizes outside 64 to 2048 px are clamped by the package.
            $response = $pending->generate()
                ->format($format)
                ->size($request->integer('size', 480))
                ->toResponse($request);
        } catch (UnsupportedFormatException) {
            abort(404); // JPG without the GD extension.
        }

        if ($request->boolean('download')) {
            // $format is one of svg, png, jpg: the route accepts nothing else.
            $response->headers->set('Content-Disposition', 'attachment; filename="vietqr.'.$format.'"');
        }

        return $response;
    }

    /**
     * The form fields as strings; anything else in the query string (arrays, extra keys) is dropped.
     *
     * @return array<string, string>
     */
    private function input(Request $request): array
    {
        $input = [];
        foreach (array_keys(self::RULES) as $field) {
            $value = $request->query($field);
            $input[$field] = is_string($value) ? trim($value) : '';
        }

        return $input;
    }

    /**
     * @param  array<string, string>  $input
     * @return array{0: PendingTransfer|null, 1: MessageBag}
     */
    private function transfer(array $input): array
    {
        $validator = Validator::make($input, self::RULES, self::MESSAGES);
        if ($validator->fails()) {
            return [null, $validator->errors()];
        }

        $pending = VietQr::make($input['bank'], $input['account'])
            ->amount($input['amount'] !== '' ? $input['amount'] : null)
            ->memo($input['memo'] !== '' ? $input['memo'] : null)
            ->accountName($input['name'] !== '' ? $input['name'] : null);

        try {
            $pending->transfer();
        } catch (InvalidTransferException $e) {
            // The exception names the field at fault and its message never repeats the rejected value.
            [$field, $message] = self::PROBLEMS[$e->field] ?? ['bank', $e->getMessage()];
            $message = str_replace(':memo', (string) config('vietqr.memo_max_length', 50), $message);

            return [null, new MessageBag([$field => [$message]])];
        }

        return [$pending, new MessageBag];
    }
}
