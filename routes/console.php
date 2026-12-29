<?php

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Schedule::command('app:sale:refresh-item-prices')->everyFifteenMinutes()->withoutOverlapping()->runInBackground();
Schedule::command('app:sale:refresh-item-stock-snapshot')->everyTenMinutes()->withoutOverlapping()->runInBackground();
Schedule::command('app:sale:fetcher-error-morning-report')->dailyAt('08:00')->withoutOverlapping()->runInBackground();

Schedule::command('app:update-currency-rate')->hourly()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:update-currency-rate executed successfully.'));
Schedule::command('app:price-text-message-notification-command')->hourly()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:price-text-message-notification-command executed successfully.'));
Schedule::command('app:sepidar:alert-on-new-invoice-command')->everyMinute()->withoutOverlapping()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:sepidar:alert-on-new-invoice-command executed successfully.'));
Schedule::command('app:sepidar:alert-on-late-invoice-edit-command')->everyMinute()->withoutOverlapping()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:sepidar:alert-on-late-invoice-edit-command executed successfully.'));
Schedule::command('app:voip:import-phones-from-sepidar')->dailyAt('00:00')->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:voip:import-phones-from-sepidar executed successfully.'));
Schedule::command('app:workspace:generate-recurring-tasks')->dailyAt('08:00')->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:workspace:generate-recurring-tasks executed successfully.'));
Schedule::command('app:day-check-creation-command')->dailyAt('08:00')->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:day-check-creation-command executed successfully.'));
Schedule::command('app:warehouse:warranty-shipment-overdue-command')->dailyAt('09:00')->withoutOverlapping()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:warehouse:warranty-shipment-overdue-command executed successfully.'));
Schedule::command('app:follow-up-command')->dailyAt('08:00')->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:follow-up-command executed successfully.'))->days([0, 1, 2, 3, 4, 6]);
Schedule::command('app:cash-back-discount-code-command')->hourly()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:cash-back-discount-code-command executed successfully.'));
Schedule::command('app:setaregan-co:send-paid-order-bale-notification')->everyTwoMinutes()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:setaregan-co:send-paid-order-bale-notification executed successfully.'));
Schedule::command('app:quick-pricing-in-stock-cluster-command')->hourly()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:quick-pricing-in-stock-cluster-command executed successfully.'));
Schedule::command('app:dashboard:cache-bank-month-balances')->dailyAt('01:30')->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:dashboard:cache-bank-month-balances executed successfully.'));
Schedule::command('app:hr:attendance-alert-command reminder')->dailyAt('08:45')->withoutOverlapping()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:hr:attendance-alert-command reminder executed successfully.'));
Schedule::command('app:hr:attendance-alert-command absent')->dailyAt('09:15')->withoutOverlapping()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:hr:attendance-alert-command absent executed successfully.'));
Schedule::command('app:hr:attendance-alert-command clock_out')->thursdays()->at('14:30')->withoutOverlapping()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:hr:attendance-alert-command clock_out (thursday) executed successfully.'));
Schedule::command('app:hr:attendance-alert-command clock_out')->days([6, 0, 1, 2, 3])->at('18:30')->withoutOverlapping()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:hr:attendance-alert-command clock_out executed successfully.'));
Schedule::command('app:crm:analyze-daily-call-report')->dailyAt('04:00')->withoutOverlapping()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:crm:analyze-daily-call-report executed successfully.'));
Schedule::command('app:crm:opportunity-activity-due-reminder')->dailyAt('07:00')->withoutOverlapping()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:crm:opportunity-activity-due-reminder executed successfully.'));
Schedule::command('app:sync-item-usdt-prices-incremental')->everyFiveMinutes()->withoutOverlapping()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:sync-item-usdt-prices-incremental executed successfully.'));
Schedule::command('app:sync-item-usdt-prices')->dailyAt('22:00')->withoutOverlapping()->runInBackground()->onSuccess(fn () => Log::info('Scheduled app:sync-item-usdt-prices executed successfully.'));
