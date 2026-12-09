<?php

namespace App\Services;

use Google\Client;
use Google\Service\Drive;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

class PartnerOperationsWorkbookService
{
    public function __construct(
        private readonly PartnerOperationsDataService $dataService
    ) {
    }

    public function driveFileId(): string
    {
        $fileId = (string) config('services.partner_workbook.drive_file_id');

        if ($fileId === '') {
            throw new RuntimeException(
                'Partner workbook Drive file ID is not configured.'
            );
        }

        return $fileId;
    }

    public function workingDirectory(): string
    {
        $directory = storage_path('app/private/partner-workbook');

        if (! is_dir($directory)) {
            throw new RuntimeException(
                'Partner workbook working directory does not exist.'
            );
        }

        if (! is_writable($directory)) {
            throw new RuntimeException(
                'Partner workbook working directory is not writable.'
            );
        }

        return $directory;
    }

    public function localWorkbookPath(): string
    {
        return $this->workingDirectory()
            . DIRECTORY_SEPARATOR
            . 'T-Ride_Investisseur_Base.xlsx';
    }

    public function generatedWorkbookPath(): string
    {
        return $this->workingDirectory()
            . DIRECTORY_SEPARATOR
            . 'T-Ride_Investisseur_Generated.xlsx';
    }

    public function rows()
    {
        return $this->dataService->rows();
    }

    private function drive(): Drive
    {
        $credentials = env('GOOGLE_APPLICATION_CREDENTIALS');

        if (! $credentials || ! is_file($credentials)) {
            throw new RuntimeException(
                'Google service-account credentials are unavailable.'
            );
        }

        $client = new Client();
        $client->setAuthConfig($credentials);

        // DRIVE is required for this existing shared workbook.
        $client->addScope(Drive::DRIVE);

        return new Drive($client);
    }

    /**
     * Download the existing investor workbook.
     *
     * Read only: does not modify Google Drive.
     */
    public function download(): string
    {
        $response = $this->drive()->files->get(
            $this->driveFileId(),
            ['alt' => 'media']
        );

        $contents = $response->getBody()->getContents();

        if ($contents === '') {
            throw new RuntimeException(
                'Downloaded partner workbook is empty.'
            );
        }

        if (file_put_contents($this->localWorkbookPath(), $contents) === false) {
            throw new RuntimeException(
                'Unable to save downloaded partner workbook.'
            );
        }

        return $this->localWorkbookPath();
    }

    /**
     * Generate a new local workbook from Laravel data.
     *
     * IMPORTANT:
     * This method does NOT upload anything to Google Drive.
     */
    public function generateLocal(): array
    {
        $source = $this->download();
        $destination = $this->generatedWorkbookPath();

        /** @var Spreadsheet $book */
        $book = IOFactory::load($source);

        foreach ([
            'Investor Dashboard',
            'T-Ride Capital Basis',
            'Investor Returns',
            'Daily Operations',
        ] as $requiredSheet) {
            if (! $book->sheetNameExists($requiredSheet)) {
                throw new RuntimeException(
                    "Required worksheet missing: {$requiredSheet}"
                );
            }
        }

        $rows = $this->rows();

        $bookedRevenue = round(
            (float) $rows->sum('trip_revenue'),
            2
        );

        $collectedRevenue = round(
            (float) $rows->sum('collected_revenue'),
            2
        );

        $projectedMargin = round(
            (float) $rows->sum('projected_margin'),
            2
        );

        $finalMargin = round(
            (float) $rows->sum('final_margin'),
            2
        );

        /*
         * For now this remains deliberately conservative.
         * Collected cash is NOT automatically distributable profit.
         */
        $cashDistributableToday = 0.0;

        /*
         * ---------------------------------------------------------
         * DAILY OPERATIONS
         * ---------------------------------------------------------
         */
        $operations = $book->getSheetByName('Daily Operations');

        // Preserve row 1 headers and remove previous synchronized data.
        $highestRow = $operations->getHighestRow();

        if ($highestRow >= 2) {
            $operations->removeRow(2, $highestRow - 1);
        }

        $excelRow = 2;

        foreach ($rows as $row) {
            $values = [
                $row['date'],
                $row['booking_id'],
                $row['partner_customer'],
                $row['service'],
                $row['trip_type'],
                $row['city_route'],
                $row['driver'],
                $row['status'],
                $row['scheduled_at'],
                $row['completed_at'],
                $row['miles'],
                $row['wait_minutes'],
                $row['trip_revenue'],
                $row['collected_revenue'],
                $row['driver_base_pay'],
                $row['wait_amount'],
                $row['projected_driver_pay'],
                $row['projected_margin'],
                $row['driver_total_pay'],
                $row['final_margin'],
                $row['invoice_status'],
                $row['payout_status'],
            ];

            $column = 1;

            foreach ($values as $value) {
                $operations->setCellValue(
                    [$column, $excelRow],
                    $value
                );

                $column++;
            }

            $excelRow++;
        }

        /*
         * ---------------------------------------------------------
         * INVESTOR DASHBOARD
         * ---------------------------------------------------------
         */
        $dashboard = $book->getSheetByName('Investor Dashboard');

        $dashboard->setCellValue('B7', $bookedRevenue);
        $dashboard->setCellValue('B8', $collectedRevenue);
        $dashboard->setCellValue('B9', $projectedMargin);
        $dashboard->setCellValue('B10', $finalMargin);

        $dashboard->setCellValue('B15', $collectedRevenue);
        $dashboard->setCellValue('B16', $cashDistributableToday);

        $asOf = now()->toDateString();

        foreach (['D7', 'D8', 'D9', 'D10'] as $cell) {
            $dashboard->setCellValue($cell, $asOf);
        }

        if ($collectedRevenue <= 0) {
            $dashboard->setCellValue(
                'B17',
                'No customer revenue is currently recorded as collected; '
                .'booked revenue and operating margin are not the same as '
                .'cash available for investor distribution.'
            );
        } else {
            $dashboard->setCellValue(
                'B17',
                'Customer collections are recorded, but collected revenue '
                .'is not automatically distributable profit. Expenses, '
                .'reserves, taxes and the executed investment agreement '
                .'must be considered before any distribution.'
            );
        }

        /*
         * ---------------------------------------------------------
         * INVESTOR RETURNS
         * ---------------------------------------------------------
         *
         * B6 remains the investor-editable investment amount.
         * B7 remains linked to T-Ride Capital Basis!C14.
         * We do NOT modify the $960,000 capital basis here.
         */
        $returns = $book->getSheetByName('Investor Returns');

        $returns->setCellValue('B13', $bookedRevenue);
        $returns->setCellValue('B14', $collectedRevenue);
        $returns->setCellValue('B15', $projectedMargin);
        $returns->setCellValue('B16', $finalMargin);
        $returns->setCellValue('B17', $cashDistributableToday);

        /*
         * Force recalculation when opened in Excel/Google Drive.
         */
        $book->getCalculationEngine()->clearCalculationCache();

        $writer = new Xlsx($book);
        $writer->setPreCalculateFormulas(true);
        $writer->save($destination);

        $book->disconnectWorksheets();
        unset($book);

        return [
            'source' => $source,
            'generated' => $destination,
            'rows' => $rows->count(),
            'booked_revenue' => $bookedRevenue,
            'collected_revenue' => $collectedRevenue,
            'projected_margin' => $projectedMargin,
            'final_margin' => $finalMargin,
            'cash_distributable_today' => $cashDistributableToday,
            'drive_uploaded' => false,
        ];
    }

    /**
     * Upload the generated workbook to the existing Google Drive file.
     * The existing Drive file ID is preserved.
     */
    public function uploadGenerated(): array
    {
        $path = $this->generatedWorkbookPath();

        if (! is_file($path) || filesize($path) === 0) {
            throw new RuntimeException(
                'Generated investor workbook does not exist or is empty.'
            );
        }

        // Validate workbook before touching Google Drive.
        $book = IOFactory::load($path);

        foreach ([
            'Investor Dashboard',
            'T-Ride Capital Basis',
            'Investor Returns',
            'Daily Operations',
        ] as $requiredSheet) {
            if (! $book->sheetNameExists($requiredSheet)) {
                $book->disconnectWorksheets();

                throw new RuntimeException(
                    "Generated workbook is missing worksheet: {$requiredSheet}"
                );
            }
        }

        // Protect against uploading a workbook with the wrong capital basis.
        $capital = $book
            ->getSheetByName('T-Ride Capital Basis')
            ->getCell('C14')
            ->getCalculatedValue();

        if (round((float) $capital, 2) !== 960000.00) {
            $book->disconnectWorksheets();

            throw new RuntimeException(
                'Capital-basis safety check failed.'
            );
        }

        $book->disconnectWorksheets();
        unset($book);

        $drive = $this->drive();

        // Verify the remote target before replacing its contents.
        $remote = $drive->files->get(
            $this->driveFileId(),
            [
                'fields' => 'id,name,mimeType,capabilities',
            ]
        );

        if (
            $remote->getId() !== $this->driveFileId()
            || $remote->getName() !== 'T-Ride_Investisseur_Base.xlsx'
            || $remote->getMimeType()
                !== 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        ) {
            throw new RuntimeException(
                'Drive target safety check failed.'
            );
        }

        if (
            ! $remote->getCapabilities()
            || ! $remote->getCapabilities()->getCanEdit()
        ) {
            throw new RuntimeException(
                'Service account cannot edit the investor workbook.'
            );
        }

        $updated = $drive->files->update(
            $this->driveFileId(),
            new \Google\Service\Drive\DriveFile(),
            [
                'data' => file_get_contents($path),
                'mimeType' =>
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'uploadType' => 'media',
                'fields' => 'id,name,mimeType,size,modifiedTime',
            ]
        );

        return [
            'drive_uploaded' => true,
            'id' => $updated->getId(),
            'name' => $updated->getName(),
            'mime_type' => $updated->getMimeType(),
            'size' => $updated->getSize(),
            'modified_at' => $updated->getModifiedTime(),
        ];
    }

    public function diagnostics(): array
    {
        $rows = $this->rows();

        return [
            'drive_file_id' => $this->driveFileId(),
            'working_directory' => $this->workingDirectory(),
            'local_workbook_path' => $this->localWorkbookPath(),

            'rows' => $rows->count(),

            'booked_revenue' => round(
                (float) $rows->sum('trip_revenue'),
                2
            ),

            'collected_revenue' => round(
                (float) $rows->sum('collected_revenue'),
                2
            ),

            'projected_driver_pay' => round(
                (float) $rows->sum('projected_driver_pay'),
                2
            ),

            'projected_margin' => round(
                (float) $rows->sum('projected_margin'),
                2
            ),

            'final_driver_pay' => round(
                (float) $rows->sum('driver_total_pay'),
                2
            ),

            'final_margin' => round(
                (float) $rows->sum('final_margin'),
                2
            ),
        ];
    }
}
