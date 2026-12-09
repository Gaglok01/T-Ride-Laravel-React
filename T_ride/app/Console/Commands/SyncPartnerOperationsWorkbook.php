<?php

namespace App\Console\Commands;

use App\Services\PartnerOperationsWorkbookService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncPartnerOperationsWorkbook extends Command
{
    protected $signature = 'partner-workbook:sync';

    protected $description = 'Synchronize T-Ride investor workbook with current operational data';

    public function handle(
        PartnerOperationsWorkbookService $service
    ): int {
        $lock = cache()->lock(
            'partner-workbook-sync',
            1800
        );

        if (! $lock->get()) {
            $this->warn('Partner workbook sync already running.');

            return self::SUCCESS;
        }

        try {
            $this->info('Generating investor workbook...');

            $generated = $service->generateLocal();

            $this->info(
                'Rows: '.$generated['rows']
            );

            $this->info(
                'Booked revenue: $'
                .number_format($generated['booked_revenue'], 2)
            );

            $this->info(
                'Collected revenue: $'
                .number_format($generated['collected_revenue'], 2)
            );

            $this->info(
                'Projected margin: $'
                .number_format($generated['projected_margin'], 2)
            );

            $this->info(
                'Final margin: $'
                .number_format($generated['final_margin'], 2)
            );

            $this->info('Uploading to Google Drive...');

            $uploaded = $service->uploadGenerated();

            Log::info('Partner investor workbook synchronized.', [
                'rows' => $generated['rows'],
                'booked_revenue' => $generated['booked_revenue'],
                'collected_revenue' => $generated['collected_revenue'],
                'projected_margin' => $generated['projected_margin'],
                'final_margin' => $generated['final_margin'],
                'drive_file_id' => $uploaded['id'],
                'drive_modified_at' => $uploaded['modified_at'],
            ]);

            $this->newLine();
            $this->info('PARTNER_WORKBOOK_SYNC=OK');
            $this->line(
                'DRIVE_FILE_ID='.$uploaded['id']
            );
            $this->line(
                'MODIFIED_AT='.$uploaded['modified_at']
            );

            return self::SUCCESS;

        } catch (Throwable $e) {
            Log::error('Partner investor workbook synchronization failed.', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
            ]);

            $this->error('PARTNER_WORKBOOK_SYNC=FAILED');
            $this->error(
                get_class($e).': '.$e->getMessage()
            );

            return self::FAILURE;

        } finally {
            $lock->release();
        }
    }
}
