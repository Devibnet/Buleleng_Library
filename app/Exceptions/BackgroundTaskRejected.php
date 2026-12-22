<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Aturan bisnis menolak proses (mis. No. Induk ternyata sudah dipakai, pendaftar sudah diputuskan admin lain).
 * Pesannya ditampilkan ke petugas apa adanya dan proses tidak dicoba ulang.
 */
class BackgroundTaskRejected extends RuntimeException
{
}
