<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR;

use anhtuank7c\VietQR\Contracts\BankRepository;
use anhtuank7c\VietQR\Exceptions\InvalidTransferException;
use anhtuank7c\VietQR\Exceptions\UnsupportedFormatException;
use anhtuank7c\VietQR\Qr\ErrorCorrection;
use Illuminate\Support\Traits\Conditionable;

/**
 * Fluent description of a transfer. Nothing is validated until a result is asked for.
 */
final class PendingTransfer
{
    use Conditionable;

    private ?string $bank;

    private ?string $account;

    private ?string $accountName;

    private int|string|null $amount = null;

    private ?string $memo = null;

    /**
     * @param  array<string, mixed>  $config  The "vietqr" configuration.
     */
    public function __construct(private readonly BankRepository $banks, private readonly array $config = [])
    {
        $this->bank = self::stringOrNull($config['account']['bank'] ?? null);
        $this->account = self::stringOrNull($config['account']['number'] ?? null);
        $this->accountName = self::stringOrNull($config['account']['name'] ?? null);
    }

    /**
     * The receiving bank: a 6-digit BIN, a bank code or a short name ("970436", "VCB", "Vietcombank").
     */
    public function bank(string $bank): static
    {
        $this->bank = $bank;

        return $this;
    }

    /**
     * The receiving account number.
     */
    public function account(string $number): static
    {
        $this->account = $number;

        return $this;
    }

    /**
     * The account holder's name. It is shown on Quick Link images; the QR payload does not carry it.
     */
    public function accountName(?string $name): static
    {
        $this->accountName = $name;

        return $this;
    }

    /**
     * The amount in whole dong. null, '' or 0 leaves it to the payer.
     */
    public function amount(int|string|null $amount): static
    {
        $this->amount = $amount;

        return $this;
    }

    /**
     * The transfer description. Accents and characters other than letters, digits and spaces are removed.
     */
    public function memo(?string $memo): static
    {
        $this->memo = $memo;

        return $this;
    }

    /**
     * Validate and normalize what was given.
     *
     * @throws InvalidTransferException
     */
    public function transfer(): Transfer
    {
        $account = trim((string) $this->account);
        if ($account === '') {
            throw InvalidTransferException::missingAccount();
        }

        return Transfer::make(
            $this->resolveBin(),
            $account,
            $this->amount,
            $this->memo,
            $this->accountName,
            (int) ($this->config['memo_max_length'] ?? 50),
        );
    }

    /**
     * The text of the QR code.
     *
     * @throws InvalidTransferException
     */
    public function payload(): string
    {
        return $this->transfer()->payload();
    }

    /**
     * The QR code, to be rendered as SVG, PNG or JPG.
     *
     * @throws InvalidTransferException
     * @throws UnsupportedFormatException when the configured format is unknown.
     */
    public function generate(): QrCode
    {
        $qr = (array) ($this->config['qr'] ?? []);

        return new QrCode(
            $this->transfer(),
            Format::parse((string) ($qr['format'] ?? 'svg')),
            (int) ($qr['size'] ?? 480),
            (int) ($qr['margin'] ?? 4),
            ErrorCorrection::tryFrom(strtoupper((string) ($qr['error_correction'] ?? 'M'))) ?? ErrorCorrection::Medium,
            (int) ($qr['jpeg_quality'] ?? 90),
        );
    }

    /**
     * The URL of a template image drawn by img.vietqr.io. No request is made here.
     *
     * @param  Template|string|null  $template  Defaults to config vietqr.quick_link.template.
     * @param  Format|string|null  $format  Defaults to config vietqr.quick_link.format.
     *
     * @throws InvalidTransferException
     * @throws UnsupportedFormatException
     */
    public function quickLink(Template|string|null $template = null, Format|string|null $format = null): string
    {
        $defaults = (array) ($this->config['quick_link'] ?? []);

        return QuickLink::build(
            $this->transfer(),
            $template ?? (string) ($defaults['template'] ?? Template::Compact2->value),
            $format ?? (string) ($defaults['format'] ?? Format::Png->value),
            (string) ($defaults['url'] ?? QuickLink::BASE_URL),
        );
    }

    private function resolveBin(): string
    {
        $bank = trim((string) $this->bank);
        if ($bank === '') {
            throw InvalidTransferException::missingBank();
        }

        // A BIN needs no lookup, so banks missing from the list still work.
        if (preg_match('/\A[0-9]{6}\z/', $bank) === 1) {
            return $bank;
        }

        return $this->banks->find($bank)?->bin ?? throw InvalidTransferException::unknownBank();
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
