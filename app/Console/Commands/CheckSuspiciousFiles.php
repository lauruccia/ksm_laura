<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Finder\Finder;

/**
 * Cerca file che non dovrebbero esserci: script eseguibili in public/ e nelle
 * cartelle dei caricamenti. Dopo una compromissione e' li' che si nascondono
 * pagine di spam e accessi di servizio; il deploy non toglie i file cancellati
 * dal repository, quindi qualcosa puo' restare per anni.
 *
 * In public/ l'unico script ammesso e' index.php. Nei caricamenti
 * (storage/app/public) non ne e' ammesso nessuno.
 */
class CheckSuspiciousFiles extends Command
{
    protected $signature = 'ksm:check-files';

    protected $description = 'Segnala script e file eseguibili fuori posto in public/ e nei caricamenti';

    private const SCRIPTS = 'php,php3,php4,php5,php7,php8,phtml,pht,phps,phar,cgi,pl,py,sh,exe,jsp,asp,aspx';

    public function handle(): int
    {
        $found = [];

        foreach ($this->scan(public_path(), self::SCRIPTS) as $path) {
            if ($path !== public_path('index.php')) {
                $found[] = $path;
            }
        }

        foreach ($this->scan(storage_path('app/public'), self::SCRIPTS.',htaccess') as $path) {
            $found[] = $path;
        }

        if ($found === []) {
            $this->info('Nessun file sospetto.');

            return self::SUCCESS;
        }

        foreach ($found as $path) {
            $this->warn($path);
        }

        Log::alert('File sospetti trovati in public/ o nei caricamenti', ['files' => $found]);

        return self::FAILURE;
    }

    /** @return list<string> */
    private function scan(string $directory, string $extensions): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $names = array_map(fn (string $ext) => '*.'.$ext, explode(',', $extensions));

        $finder = Finder::create()->files()->ignoreDotFiles(false)->ignoreUnreadableDirs()->in($directory)->name($names);

        // L'.htaccess vero e' quello di public/: nei caricamenti non ci deve essere.
        if (str_contains($extensions, 'htaccess')) {
            $finder->name('.htaccess');
        }

        $paths = [];
        foreach ($finder as $file) {
            $paths[] = $file->getPathname();
        }

        return $paths;
    }
}
