<?php

declare(strict_types=1);

namespace Workshop\Photos\Infrastructure;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Workshop\Photos\Application\PhotoFiles;
use Workshop\Photos\Application\PhotoOwners;
use Workshop\Photos\Application\PhotoProcessor;
use Workshop\Photos\Application\Queries\PhotoQueries;
use Workshop\Photos\Domain\PhotoRepository;
use Workshop\Photos\Infrastructure\Http\V1\PhotoController;
use Workshop\Photos\Infrastructure\Persistence\EloquentPhotoQueries;
use Workshop\Photos\Infrastructure\Persistence\EloquentPhotoRepository;

/**
 * Ensambla el módulo: enlaza cada puerto con su adaptador y monta las rutas
 * HTTP. Los archivos van al disco privado `local` (storage/app/private).
 */
final class PhotosServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        PhotoRepository::class => EloquentPhotoRepository::class,
        PhotoQueries::class => EloquentPhotoQueries::class,
        PhotoOwners::class => ModulePhotoOwners::class,
        PhotoProcessor::class => GdPhotoProcessor::class,
    ];

    public function register(): void
    {
        $disk = fn (): Filesystem => Storage::disk('local');

        $this->app->bind(PhotoFiles::class, fn (): PhotoFiles => new StoragePhotoFiles($disk()));
        $this->app->when(PhotoController::class)->needs(Filesystem::class)->give($disk);
    }

    public function boot(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware(['api', 'auth:sanctum'])
            ->prefix('api/v1')
            ->group(__DIR__.'/Http/V1/routes.php');
    }
}
