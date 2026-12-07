<?php

declare(strict_types=1);

/*
 * Uso: php keep-mtimes.php <release nuevo> <release anterior>
 *
 * A cada archivo del release nuevo que es idéntico al del anterior le pone
 * la fecha del anterior. Los que cambiaron quedan con la fecha de hoy: la
 * subida por FTP (lftp --only-newer) solo manda esos.
 */

[, $next, $previous] = $argv + [null, null, null];

if (! is_string($next) || ! is_string($previous) || ! is_dir($next)) {
    fwrite(STDERR, "Uso: php keep-mtimes.php <release nuevo> <release anterior>\n");
    exit(1);
}

if (! is_dir($previous)) {
    exit(0);
}

$kept = 0;
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($next, FilesystemIterator::SKIP_DOTS));

foreach ($files as $file) {
    if (! $file instanceof SplFileInfo || ! $file->isFile() || $file->isLink()) {
        continue;
    }

    $old = $previous.substr($file->getPathname(), strlen($next));

    if (is_file($old) && filesize($old) === $file->getSize() && hash_file('xxh3', $old) === hash_file('xxh3', $file->getPathname())) {
        touch($file->getPathname(), (int) filemtime($old));
        $kept++;
    }
}

echo "Sin cambios desde el release anterior: {$kept} archivos.\n";
