<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use Workshop\Audit\Infrastructure\AuditServiceProvider;
use Workshop\Catalog\Infrastructure\CatalogServiceProvider;
use Workshop\Collaborators\Infrastructure\CollaboratorsServiceProvider;
use Workshop\Customers\Infrastructure\CustomersServiceProvider;
use Workshop\Payments\Infrastructure\PaymentsServiceProvider;
use Workshop\Photos\Infrastructure\PhotosServiceProvider;
use Workshop\Portal\Infrastructure\PortalServiceProvider;
use Workshop\Quotes\Infrastructure\QuotesServiceProvider;
use Workshop\Shared\Infrastructure\SharedServiceProvider;
use Workshop\WorkOrders\Infrastructure\WorkOrdersServiceProvider;

return [
    AppServiceProvider::class,
    SharedServiceProvider::class,
    AuditServiceProvider::class,
    CustomersServiceProvider::class,
    CatalogServiceProvider::class,
    QuotesServiceProvider::class,
    WorkOrdersServiceProvider::class,
    PaymentsServiceProvider::class,
    CollaboratorsServiceProvider::class,
    PhotosServiceProvider::class,
    PortalServiceProvider::class,
];
