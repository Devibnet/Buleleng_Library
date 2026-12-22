<?php

namespace App\Jobs;

use App\Models\Admin;
use App\Services\CatalogEntryService;
use Illuminate\Http\Request;

/** Simpan katalog baru dari Entri Katalog di latar belakang. */
class CreateCatalogJob extends AdminBackgroundJob
{
    public function __construct(
        string $taskId,
        int $adminId,
        array $requestContext,
        public array $validated,
        public array $itemNumbers,
    ) {
        parent::__construct($taskId, $adminId, $requestContext);
    }

    protected function process(Admin $admin, Request $request): array
    {
        $saved = app(CatalogEntryService::class)->create($this->validated, $this->itemNumbers, $admin, $request);
        $catalog = $saved['catalog'];
        $copies = count($saved['collections']);

        return [
            "Katalog \"{$catalog->title}\" berhasil disimpan bersama {$copies} eksemplar.",
            ['catalog_id' => $catalog->id, 'title' => $catalog->title, 'copies' => $copies],
        ];
    }
}
