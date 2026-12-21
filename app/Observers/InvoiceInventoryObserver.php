<?php

declare(strict_types=1);

namespace App\Observers;

use App\Domain\InventoryService;
use App\Models\Invoice;

/** Keeps stock in step with bills: a new bill uses up its recipes, a cancelled bill puts them back. */
final class InvoiceInventoryObserver
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function created(Invoice $invoice): void
    {
        if ($invoice->status === Invoice::STATUS_PAID) {
            $this->inventory->deductForInvoice($invoice);
        }
    }

    public function updated(Invoice $invoice): void
    {
        if ($invoice->wasChanged('status') && $invoice->status === Invoice::STATUS_CANCELLED) {
            $this->inventory->restoreForInvoice($invoice);
        }
    }
}
