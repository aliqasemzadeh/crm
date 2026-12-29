<?php

use App\Http\Controllers\Panels\Hr\HrAttachmentController;
use App\Http\Controllers\Panels\Hr\MonthlyAttendancePdfController;
use App\Http\Controllers\Panels\ServiceCenter\RepairPdfController;
use App\Livewire\Panels\Accounting\FullReport\Party;
use App\Livewire\Panels\Administrator\Announcement\Index;
use App\Livewire\Panels\Customer\Invoice\History;
use App\Livewire\Panels\Customer\Invoice\View;
use App\Livewire\Panels\Workspace\Review\User\Board;
use App\Livewire\Panels\Workspace\Task\Assigns;
use App\Livewire\Panels\Workspace\Task\Create;
use App\Livewire\Panels\Workspace\Task\Edit;
use App\Models\Sepidar\INV\ItemImage;
use App\Models\ShortLink;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

Route::middleware(['guest'])->group(function () {
    Route::livewire('/login', 'pages::auth.login')->name('login');
    Route::livewire('/register', 'pages::auth.register')->name('register');
});

Route::livewire('/forget-password', 'pages::auth.forget-password')->name('forget-password');
Route::livewire('/change-password/{token}', 'pages::auth.change-password')->name('change-password');

Route::middleware(['auth', 'local.network'])->group(function () {
    Route::livewire('/panels/crm/dashboard/index', 'pages::panels.crm.dashboard.index')->name('panels.crm.dashboard.index');
    Route::livewire('/panels/crm/customer/index', 'pages::panels.crm.customer.index')->name('panels.crm.customer.index');
    Route::livewire('/panels/crm/customer/{customer}/view', 'pages::panels.crm.customer.view')->name('panels.crm.customer.view');
    Route::livewire('/panels/crm/opportunity/index', 'pages::panels.crm.opportunity.index')->name('panels.crm.opportunity.index');
    Route::livewire('/panels/crm/opportunity/{opportunity}/view', 'pages::panels.crm.opportunity.view')->name('panels.crm.opportunity.view');
    Route::livewire('/panels/crm/call-analysis/index', 'pages::panels.crm.call-analysis.index')->name('panels.crm.call-analysis.index');
    Route::livewire('/panels/crm/follow-up/index', 'pages::panels.crm.follow-up.index')->name('panels.crm.follow-up.index');
    Route::livewire('/panels/crm/cash-back-rule/index', 'pages::panels.crm.cash-back-rule.index')->name('panels.crm.cash-back-rule.index');
    Route::livewire('/panels/crm/cash-back-generator/index', 'pages::panels.crm.cash-back-generator.index')->name('panels.crm.cash-back-generator.index');
    Route::livewire('/panels/crm/return/index', 'pages::panels.crm.return.index')->name('panels.crm.return.index');
    Route::livewire('/panels/crm/report/index', 'pages::panels.crm.report.index')->name('panels.crm.report.index');

    Route::livewire('/', 'pages::panels.user.dashboard.index')->name('home');
    Route::livewire('/panels/user/dashboard/index', 'pages::panels.user.dashboard.index')->name('panels.user.dashboard.index');
    Route::livewire('/panels/user/setting/change-password', 'pages::panels.user.setting.change-password')->name('panels.user.setting.change-password');
    Route::livewire('/panels/user/setting/change-email', 'pages::panels.user.setting.change-email')->name('panels.user.setting.change-email');
    Route::livewire('/panels/user/setting/change-mobile', 'pages::panels.user.setting.change-mobile')->name('panels.user.setting.change-mobile');
    Route::livewire('/panels/user/setting/bale', 'pages::panels.user.setting.bale')->name('panels.user.setting.bale');

    Route::livewire('/panels/administrator/dashboard/index', 'pages::panels.administrator.dashboard.index')->name('panels.administrator.dashboard.index');
    Route::livewire('/panels/administrator/user-management/user/index', 'pages::panels.administrator.user-management.user.index')->name('panels.administrator.user-management.user.index');
    Route::livewire('/panels/administrator/user-management/role/index', 'pages::panels.administrator.user-management.role.index')->name('panels.administrator.user-management.role.index');
    Route::livewire('/panels/administrator/user-management/permission/index', 'pages::panels.administrator.user-management.permission.index')->name('panels.administrator.user-management.permission.index');
    Route::livewire('/panels/administrator/setting-management/function/index', App\Livewire\Panels\Administrator\SettingManagement\Function\Index::class)->name('panels.administrator.setting-management.function.index');
    Route::livewire('/panels/administrator/setting-management/option/index', 'pages::panels.administrator.setting-management.option.index')->name('panels.administrator.setting-management.option.index');
    Route::livewire('/panels/administrator/announcement/index', Index::class)->name('panels.administrator.announcement.index');
    Route::livewire('/panels/administrator/calender/index', 'pages::panels.administrator.calender.index')->name('panels.administrator.calender.index');
    Route::livewire('/panels/administrator/item-day-check/index', 'pages::panels.administrator.item-day-check.index')->name('panels.administrator.item-day-check.index');
    Route::livewire('/panels/administrator/currency-rate/index', 'pages::panels.administrator.currency-rate.index')->name('panels.administrator.currency-rate.index');
    Route::livewire('/panels/administrator/performance/invoice/index', 'pages::panels.administrator.performance.invoice.index')->name('panels.administrator.performance.invoice.index');

    Route::livewire('/panels/service-center/dashboard/index', 'pages::panels.service-center.dashboard.index')->name('panels.service-center.dashboard.index');
    Route::livewire('/panels/service-center/assembly/index', 'pages::panels.service-center.assembly.index')->name('panels.service-center.assembly.index');
    Route::livewire('/panels/service-center/repair/index', 'pages::panels.service-center.repair.index')->name('panels.service-center.repair.index');
    Route::livewire('/panels/service-center/repair/print/{repair}', 'pages::panels.service-center.repair.print')->name('panels.service-center.repair.print');
    Route::get('/panels/service-center/repair/pdf/{repair}', RepairPdfController::class)->name('panels.service-center.repair.pdf');

    Route::livewire('/panels/warehouse/dashboard/index', 'pages::panels.warehouse.dashboard.index')->name('panels.warehouse.dashboard.index');
    Route::livewire('/panels/warehouse/item/index', 'pages::panels.warehouse.item.index')->name('panels.warehouse.item.index');
    Route::livewire('/panels/warehouse/history/index', 'pages::panels.warehouse.history.index')->name('panels.warehouse.history.index');
    Route::livewire('/panels/warehouse/invoice/index', 'pages::panels.warehouse.invoice.index')->name('panels.warehouse.invoice.index');
    Route::livewire('/panels/warehouse/invoice-delivery/index', 'pages::panels.warehouse.invoice-delivery.index')->name('panels.warehouse.invoice-delivery.index');
    Route::livewire('/panels/warehouse/invoice-delivery/view/{invoice}', 'pages::panels.warehouse.invoice-delivery.view')->name('panels.warehouse.invoice-delivery.view');
    Route::livewire('/panels/warehouse/check/index', 'pages::panels.warehouse.check.index')->name('panels.warehouse.check.index');
    Route::livewire('/panels/warehouse/warranty-shipment/index', 'pages::panels.warehouse.warranty-shipment.index')->name('panels.warehouse.warranty-shipment.index');

    Route::livewire('/panels/workspace/dashboard/index', App\Livewire\Panels\Workspace\Dashboard\Index::class)->name('panels.workspace.dashboard.index');
    Route::livewire('/panels/workspace/task/index', App\Livewire\Panels\Workspace\Task\Index::class)->name('panels.workspace.task.index');
    Route::livewire('/panels/workspace/purchase-request/index', App\Livewire\Panels\Workspace\PurchaseRequest\Index::class)->name('panels.workspace.purchase-request.index');
    Route::livewire('/panels/workspace/review/index', App\Livewire\Panels\Workspace\Review\Index::class)->name('panels.workspace.review.index');
    Route::livewire('/panels/workspace/task/create', Create::class)->name('panels.workspace.task.create');
    Route::livewire('/panels/workspace/task/{task}/edit', Edit::class)->name('panels.workspace.task.edit');
    Route::livewire('/panels/workspace/task/{task}/assigns', Assigns::class)->name('panels.workspace.task.assigns');
    Route::livewire('/panels/workspace/review/user/index', App\Livewire\Panels\Workspace\Review\User\Index::class)->name('panels.workspace.review.user.index');
    Route::livewire('/panels/workspace/review/user/{user}/board', Board::class)->name('panels.workspace.review.user.board');

    Route::livewire('/panels/workspace/instruction/index', App\Livewire\Panels\Workspace\Instruction\Index::class)->name('panels.workspace.instruction.index');

    Route::livewire('/panels/accounting/dashboard/index', App\Livewire\Panels\Accounting\Dashboard\Index::class)->name('panels.accounting.dashboard.index');
    Route::livewire('/panels/accounting/bank/index', App\Livewire\Panels\Accounting\Bank\Index::class)->name('panels.accounting.bank.index');
    Route::livewire('/panels/accounting/invoice/index', App\Livewire\Panels\Accounting\Invoice\Index::class)->name('panels.accounting.invoice.index');
    Route::livewire('/panels/accounting/invoice/create', 'pages::panels.accounting.invoice.create')->name('panels.accounting.invoice.create');
    Route::livewire('/panels/accounting/invoice/edit/{invoice}', 'pages::panels.accounting.invoice.edit')->name('panels.accounting.invoice.edit');
    Route::livewire('/panels/accounting/invoice/view/{invoice}', 'pages::panels.accounting.invoice.view')->name('panels.accounting.invoice.view');
    Route::livewire('/panels/accounting/invoice/print/{invoice}', 'pages::panels.accounting.invoice.print')->name('panels.accounting.invoice.print');
    Route::livewire('/panels/accounting/inventory-receipt/index', App\Livewire\Panels\Accounting\InventoryReceipt\Index::class)->name('panels.accounting.inventory-receipt.index');
    Route::livewire('/panels/accounting/item/index', 'pages::panels.accounting.item.index')->name('panels.accounting.item.index');
    Route::livewire('/panels/accounting/item/{item}', 'pages::panels.accounting.item.show')->name('panels.accounting.item.show');
    Route::livewire('/panels/accounting/grouping/index/{groupingId?}', App\Livewire\Panels\Accounting\Grouping\Index::class)->name('panels.accounting.grouping.index');
    Route::livewire('/panels/accounting/price-note/index/{groupingId?}', App\Livewire\Panels\Accounting\PriceNote\Index::class)->name('panels.accounting.price-note.index');
    Route::livewire('/panels/accounting/party/index', App\Livewire\Panels\Accounting\Party\Index::class)->name('panels.accounting.party.index');
    Route::livewire('/panels/accounting/payment-header/index', App\Livewire\Panels\Accounting\PaymentHeader\Index::class)->name('panels.accounting.payment-header.index');
    Route::livewire('/panels/accounting/receipt-header/index', App\Livewire\Panels\Accounting\ReceiptHeader\Index::class)->name('panels.accounting.receipt-header.index');
    Route::livewire('/panels/accounting/receipt-cheque/index', App\Livewire\Panels\Accounting\ReceiptCheque\Index::class)->name('panels.accounting.receipt-cheque.index');
    Route::livewire('/panels/accounting/payment-cheque/index', App\Livewire\Panels\Accounting\PaymentCheque\Index::class)->name('panels.accounting.payment-cheque.index');
    Route::livewire('/panels/accounting/cheque-report/index', 'pages::panels.accounting.cheque-report.index')->name('panels.accounting.cheque-report.index');
    Route::livewire('/panels/accounting/cheque-period/index', 'pages::panels.accounting.cheque-period.index')->name('panels.accounting.cheque-period.index');
    Route::livewire('/panels/accounting/account/index', App\Livewire\Panels\Accounting\Account\Index::class)->name('panels.accounting.account.index');
    Route::livewire('/panels/accounting/full-report/index', App\Livewire\Panels\Accounting\FullReport\Index::class)->name('panels.accounting.full-report.index');
    Route::livewire('/panels/accounting/full-report/party/{party}', Party::class)->name('panels.accounting.full-report.party.show');
    Route::livewire('/panels/accounting/tax/index', App\Livewire\Panels\Accounting\Tax\Index::class)->name('panels.accounting.tax.index');
    Route::livewire('/panels/accounting/user/index', 'pages::panels.accounting.user.index')->name('panels.accounting.user.index');
    Route::livewire('/panels/accounting/user/{sepidarUser}/report', 'pages::panels.accounting.user.report')->name('panels.accounting.user.report');

    Route::livewire('/panels/sale/dashboard/index', 'pages::panels.sale.dashboard.index')->name('panels.sale.dashboard.index');
    Route::livewire('/panels/sale/invoice/index', 'pages::panels.sale.invoice.index')->name('panels.sale.invoice.index');
    Route::livewire('/panels/sale/invoice/create', 'pages::panels.sale.invoice.create')->name('panels.sale.invoice.create');
    Route::livewire('/panels/sale/invoice/edit/{invoice}', 'pages::panels.sale.invoice.edit')->name('panels.sale.invoice.edit');
    Route::livewire('/panels/sale/invoice/view/{invoice}', 'pages::panels.sale.invoice.view')->name('panels.sale.invoice.view');
    Route::livewire('/panels/sale/invoice/print/{invoice}', 'pages::panels.sale.invoice.print')->name('panels.sale.invoice.print');
    Route::livewire('/panels/sale/assembly/index', 'pages::panels.sale.assembly.index')->name('panels.sale.assembly.index');
    Route::livewire('/panels/sale/item/index', 'pages::panels.sale.item.index')->name('panels.sale.item.index');
    Route::livewire('/panels/sale/item/fetchers', 'pages::panels.sale.item.index')->name('panels.sale.item.fetchers');
    Route::livewire('/panels/sale/fetcher/index', 'pages::panels.sale.fetcher.index')->name('panels.sale.fetcher.index');
    Route::livewire('/panels/sale/fetcher-error/index', 'pages::panels.sale.fetcher-error.index')->name('panels.sale.fetcher-error.index');
    Route::livewire('/panels/sale/fetcher-out-of-stock/index', 'pages::panels.sale.fetcher-out-of-stock.index')->name('panels.sale.fetcher-out-of-stock.index');
    Route::livewire('/panels/sale/item/{item}/stats', 'pages::panels.sale.item.stats')->name('panels.sale.item.stats');
    Route::livewire('/panels/sale/item/{item}', 'pages::panels.sale.item.view')->name('panels.sale.item.view');
    Route::livewire('/panels/sale/item-price/index/{groupingId?}', 'pages::panels.sale.item-price.index')->whereNumber('groupingId')->name('panels.sale.item-price.index');
    Route::livewire('/panels/sale/item-cluster/index', 'pages::panels.sale.item-cluster.index')->name('panels.sale.item-cluster.index');
    Route::livewire('/panels/sale/item-cluster/create', 'pages::panels.sale.item-cluster.create')->name('panels.sale.item-cluster.create');
    Route::livewire('/panels/sale/item-cluster/{cluster}/edit', 'pages::panels.sale.item-cluster.edit')->name('panels.sale.item-cluster.edit');
    Route::livewire('/panels/sale/quick-pricing/index', 'pages::panels.sale.quick-pricing.index')->name('panels.sale.quick-pricing.index');
    Route::livewire('/panels/sale/party/index', 'pages::panels.sale.party.index')->name('panels.sale.party.index');
    Route::livewire('/panels/sale/party/{party}', 'pages::panels.sale.party.view')->name('panels.sale.party.view');

    Route::get('/item-image/{itemId}', function ($itemId) {
        return Cache::remember("item_image_$itemId", now()->addDays(7), function () use ($itemId) {
            $image = ItemImage::where('ItemRef', $itemId)->first();
            if (! $image || ! $image->Image) {
                return abort(404);
            }
            $imageData = $image->Image;
            // Handle binary if it's hexadecimal string (common in SQL Server)
            if (is_string($imageData) && str_starts_with($imageData, '0x')) {
                $imageData = pack('H*', substr($imageData, 2));
            }

            return response($imageData)->header('Content-Type', 'image/jpeg');
        });
    })->name('item.image');

    Route::livewire('/panels/hr/dashboard/index', 'pages::panels.hr.dashboard.index')->name('panels.hr.dashboard.index');
    Route::livewire('/panels/hr/attendance/index', 'pages::panels.hr.attendance.index')->name('panels.hr.attendance.index');
    Route::livewire('/panels/hr/history/index', 'pages::panels.hr.history.index')->name('panels.hr.history.index');
    Route::get('/panels/hr/history/pdf', [MonthlyAttendancePdfController::class, 'mine'])->name('panels.hr.history.pdf');
    Route::livewire('/panels/hr/days/index', 'pages::panels.hr.days.index')->name('panels.hr.days.index');
    Route::livewire('/panels/hr/check/index', 'pages::panels.hr.check.index')->name('panels.hr.check.index');
    Route::get('/panels/hr/check/pdf/{user}', [MonthlyAttendancePdfController::class, 'forUser'])->name('panels.hr.check.pdf');
    Route::get('/panels/hr/attachments/records/{record}', [HrAttachmentController::class, 'record'])->name('panels.hr.attachments.record');
    Route::get('/panels/hr/attachments/day-records/{dayRecord}', [HrAttachmentController::class, 'dayRecord'])->name('panels.hr.attachments.day-record');
    Route::livewire('/panels/administrator/user-management/hr/index', 'pages::panels.administrator.user-management.hr.index')->name('panels.administrator.user-management.hr.index');
    Route::get('/panels/administrator/user-management/hr/pdf/{user}', [MonthlyAttendancePdfController::class, 'forAdmin'])->name('panels.administrator.user-management.hr.pdf');
    Route::livewire('/panels/administrator/user-management/days/index', 'pages::panels.administrator.user-management.days.index')->name('panels.administrator.user-management.days.index');
    Route::livewire('/panels/administrator/user-management/device/index', 'pages::panels.administrator.user-management.device.index')->name('panels.administrator.user-management.device.index');
    Route::livewire('/panels/administrator/user-management/record/index', 'pages::panels.administrator.user-management.record.index')->name('panels.administrator.user-management.record.index');

    Route::livewire('/panels/report/dashboard/index', 'pages::panels.report.dashboard.index')->name('panels.report.dashboard.index');
    Route::livewire('/panels/report/site/index', 'pages::panels.report.site.index')->name('panels.report.site.index');
    Route::livewire('/panels/report/item/index', 'pages::panels.report.item.index')->name('panels.report.item.index');

    Route::livewire('/logout', 'pages::auth.logout')->name('logout');

});

Route::get('/invoice/{invoiceId}/view', View::class)
    ->name('panels.customer.invoice.view')
    ->middleware('signed');

Route::get('/customer/{partyId}/history', History::class)
    ->name('panels.customer.invoice.history')
    ->middleware('signed');

Route::livewire('/repair/{repair}/view', 'pages::panels.customer.repair.view')
    ->name('panels.customer.repair.view')
    ->middleware('signed');

Route::get('/i/{code}', function (string $code) {
    $shortLink = ShortLink::query()->where('code', $code)->first();

    if (! $shortLink || $shortLink->isExpired()) {
        abort(404);
    }

    $shortLink->increment('hits');

    return redirect()->away($shortLink->destination);
})->where('code', '[A-Za-z0-9]+')->name('short-link.redirect');
