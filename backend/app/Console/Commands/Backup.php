<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

class Backup extends Command
{
    protected $signature = 'eglise:sauvegarder';

    protected $description = 'Sauvegarde la base et les fichiers, puis supprime les anciennes sauvegardes';

    public function handle(): int
    {
        $dir = config('eglise.backup.path');
        File::ensureDirectoryExists($dir, 0700);
        $db = DB::connection()->getConfig();
        $base = $dir.'/eglise-'.now()->format('Y-m-d-His');

        if ($db['driver'] === 'sqlite') {
            $file = "{$base}.sqlite";
            DB::statement('VACUUM INTO ?', [$file]);
        } elseif ($db['driver'] === 'pgsql') {
            $file = "{$base}.dump";
            $result = Process::timeout(3600)->env(['PGPASSWORD' => (string) $db['password']])->run([
                'pg_dump', '-Fc', '-h', $db['host'], '-p', (string) $db['port'], '-U', $db['username'], '-f', $file, $db['database'],
            ]);
            if ($result->failed()) {
                File::delete($file);
                report(new \RuntimeException('Sauvegarde échouée : '.$result->errorOutput()));
                $this->error($result->errorOutput());

                return self::FAILURE;
            }
        } elseif (in_array($db['driver'], ['mysql', 'mariadb'], true)) {
            $file = "{$base}.sql";
            $result = Process::timeout(3600)->env(['MYSQL_PWD' => (string) $db['password']])->run([
                'mysqldump', '--single-transaction', '--no-tablespaces', '-h', $db['host'], '-P', (string) $db['port'], '-u', $db['username'], '--result-file='.$file, $db['database'],
            ]);
            if ($result->failed()) {
                File::delete($file);
                report(new \RuntimeException('Sauvegarde échouée : '.$result->errorOutput()));
                $this->error($result->errorOutput());

                return self::FAILURE;
            }
        } else {
            $this->error('Sauvegarde prévue pour MySQL, PostgreSQL et SQLite uniquement.');

            return self::FAILURE;
        }
        chmod($file, 0600);

        // Les fichiers déjà envoyés ne changent jamais : on ne copie que les nouveaux.
        $source = Storage::disk('local')->path('media');
        $copied = 0;
        if (is_dir($source)) {
            foreach (File::allFiles($source) as $media) {
                $target = $dir.'/media/'.$media->getRelativePathname();
                if (! is_file($target)) {
                    File::ensureDirectoryExists(dirname($target), 0700);
                    File::copy($media->getRealPath(), $target);
                    $copied++;
                }
            }
        }

        foreach (File::glob($dir.'/eglise-*') as $old) {
            if (File::lastModified($old) < now()->subDays(config('eglise.backup.keep_days'))->timestamp) {
                File::delete($old);
            }
        }
        $this->info("Sauvegarde créée : {$file} ({$copied} nouveau(x) fichier(s))");

        return self::SUCCESS;
    }
}
