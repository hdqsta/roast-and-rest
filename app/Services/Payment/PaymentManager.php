<?php

namespace App\Services\Payment;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class PaymentManager
{
    /** @var list<string> */
    public const DRIVERS = ['manual', 'midtrans', 'xendit'];

    /** @var array<string, PaymentGateway> */
    protected array $drivers = [];

    /**
     * Driver by name. Without a name the configured default is used; an
     * unknown configured default falls back to manual QRIS instead of a 500.
     */
    public function gateway(?string $name = null): PaymentGateway
    {
        $name ??= $this->defaultName();

        return $this->drivers[$name] ??= $this->resolve($name);
    }

    public function defaultName(): string
    {
        $configured = $this->misconfiguredDefault();

        if ($configured !== null) {
            Log::error("PAYMENT_GATEWAY [{$configured}] is not supported; falling back to manual QRIS.");

            return 'manual';
        }

        return (string) config('payment.default', 'manual');
    }

    /**
     * The configured default gateway name when it is not a known driver, else null.
     */
    public function misconfiguredDefault(): ?string
    {
        $configured = (string) config('payment.default', 'manual');

        return in_array($configured, self::DRIVERS, true) ? null : $configured;
    }

    protected function resolve(string $name): PaymentGateway
    {
        return match ($name) {
            'manual' => new ManualQrisGateway,
            'midtrans' => new MidtransGateway,
            'xendit' => new XenditGateway,
            default => throw new InvalidArgumentException("Payment gateway driver [{$name}] is not supported."),
        };
    }
}
