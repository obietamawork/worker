<?php

namespace App\Console\Commands;

use App\Profile\ProfileImporter;
use App\Profile\ProfileImportException;
use Illuminate\Console\Command;

class ImportProfile extends Command
{
    protected $signature = 'profil:impor';

    protected $description = 'Impor ulang dokumen profil (cover letter, data pribadi, bank jawaban, CV, dan Resume)';

    public function handle(ProfileImporter $importer): int
    {
        $dir = config('lamaran.profile_path');

        try {
            $importer->import($dir);
        } catch (ProfileImportException $e) {
            $this->error('Impor gagal. Snapshot lama tetap dipakai.');
            foreach ($e->problems() as $problem) {
                $this->line("- {$problem}");
            }

            return self::FAILURE;
        }

        $this->info("Dokumen profil berhasil diimpor dari {$dir}.");

        return self::SUCCESS;
    }
}
