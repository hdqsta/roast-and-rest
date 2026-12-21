@php($unknownGateway = app(\App\Services\Payment\PaymentManager::class)->misconfiguredDefault())

@if ($unknownGateway !== null)
    <p class="flash flash-error" role="alert">
        Gateway '{{ $unknownGateway }}' tidak dikenal, sementara memakai QRIS manual. Periksa PAYMENT_GATEWAY di .env.
    </p>
@endif
