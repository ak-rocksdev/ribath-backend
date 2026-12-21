<?php

namespace App\Services\Keuangan;

use App\Models\Bill;
use App\Models\School;
use Illuminate\Support\Facades\DB;

class BillDeletionService
{
    public function delete(string $billId): ?string
    {
        $schoolId = School::activeOrFail()->id;

        return DB::transaction(function () use ($billId, $schoolId): ?string {
            $bill = Bill::query()->where('school_id', $schoolId)->lockForUpdate()->findOrFail($billId);

            if ($bill->proofSubmissions()->exists()) {
                return 'Tagihan yang memiliki riwayat pengajuan bukti tidak dapat dihapus.';
            }

            if ($bill->payments()->exists()) {
                return 'Tidak dapat menghapus tagihan yang sudah memiliki pembayaran. Batalkan pembayaran dulu.';
            }

            $bill->delete();

            return null;
        });
    }
}
