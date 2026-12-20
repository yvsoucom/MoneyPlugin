<?php
/**
 * Legacy compatibility boundary for the pre-isolation accounting implementation.
 *
 * The previous implementation directly read and wrote Core-owned account,
 * balance, savings-log, and payment tables. It is intentionally disabled.
 * Callers must migrate to plugin-owned financial services and authenticated
 * Core REST contracts before any accounting operation can be performed.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace plugins\MoneyPlugin\src\Services\Accounting;

use LogicException;

final class AccountingService
{
    private function unavailable(): never
    {
        throw new LogicException(
            'Legacy MoneyPlugin accounting is disabled: direct Core database access is prohibited. '
            . 'Use the isolated MoneyPlugin ledger and an authenticated Core REST contract.'
        );
    }

    public function __call(string $method, array $arguments): never
    {
        $this->unavailable();
    }

    public static function __callStatic(string $method, array $arguments): never
    {
        throw new LogicException('Legacy MoneyPlugin accounting is disabled.');
    }

    public function getPlatRate($rateType): never { $this->unavailable(); }
    public function getPaytypeRate($paytype): never { $this->unavailable(); }
    public function getPaytypeName($paytype): never { $this->unavailable(); }
    public function semRecharge($tradeNo, $gateway, $amount): never { $this->unavailable(); }
    public function directMoneyPay($tradeNo, $gateway, $amount): never { $this->unavailable(); }
    public function rechargetransactionAccountingPayPal(...$arguments): never { $this->unavailable(); }
    public function rechargeTransactionAccounting(...$arguments): never { $this->unavailable(); }
    public function chargetransactionAccounting(...$arguments): never { $this->unavailable(); }
    public function moneyPayTransactionAccounting(...$arguments): never { $this->unavailable(); }
    public function donationTransactionAccounting(...$arguments): never { $this->unavailable(); }
    public function donationBrokerageTransactionAccounting(...$arguments): never { $this->unavailable(); }
    public function donationPlatformTransactionAccounting(...$arguments): never { $this->unavailable(); }
    public function moneyPayBrokerageTransactionAccounting(...$arguments): never { $this->unavailable(); }
    public function paysemansactionAccounting(...$arguments): never { $this->unavailable(); }
    public function bonussemansactionAccounting(...$arguments): never { $this->unavailable(); }
    public function sempaybrokeragetransactionAccounting(...$arguments): never { $this->unavailable(); }
    public function semtransfertransactionAccounting(...$arguments): never { $this->unavailable(); }
}
