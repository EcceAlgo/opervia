<?php

namespace App\Tests\Service;

use App\Entity\Intervention;
use App\Enum\InterventionStatus;
use App\Service\{InvoiceIssuer, WorkflowRules};
use PHPUnit\Framework\TestCase;

final class WorkflowRulesTest extends TestCase
{
    public function testCompletingAnOrderRequiresCompletedWorkAndNoUnfinishedWork(): void
    {
        $completed = (new Intervention())->setStatus(InterventionStatus::COMPLETED);
        $cancelled = (new Intervention())->setStatus(InterventionStatus::CANCELLED);
        self::assertFalse(WorkflowRules::canComplete([]));
        self::assertFalse(WorkflowRules::canComplete([$cancelled]));
        self::assertTrue(WorkflowRules::canComplete([$cancelled, $completed]));
        foreach ([InterventionStatus::PENDING, InterventionStatus::ASSIGNED, InterventionStatus::IN_PROGRESS] as $status) {
            self::assertFalse(WorkflowRules::canComplete([$completed, (new Intervention())->setStatus($status)]));
        }
    }

    public function testInvoiceArithmeticUsesExactCents(): void
    {
        self::assertSame('151.00', InvoiceIssuer::total(['150.50', '0.1', '0.20', '0.20']));
        self::assertSame('99999999.99', InvoiceIssuer::total(['99999999.99']));
        $this->expectException(\DomainException::class);
        InvoiceIssuer::total(['150.50', null]);
    }
}
