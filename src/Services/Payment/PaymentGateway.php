<?php
declare(strict_types=1);
namespace App\Services\Payment;

interface PaymentGateway
{
    /** Amount is in toman; gateway handles currency conversion. */
    public function request(int $amount, string $callback, string $description): string;
    public function paymentUrl(string $authority): string;
    /** Return verified reference; throw on rejection or indeterminate result. */
    public function verify(int $amount, string $authority): string;
}
