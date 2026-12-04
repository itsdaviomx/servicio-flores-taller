<?php

declare(strict_types=1);

namespace Workshop\Shared\Domain;

/** El recurso pedido no existe (o fue dado de baja). HTTP 404. */
abstract class NotFound extends DomainError {}
