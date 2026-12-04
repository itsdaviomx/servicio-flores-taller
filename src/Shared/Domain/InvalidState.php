<?php

declare(strict_types=1);

namespace Workshop\Shared\Domain;

/** La operación no aplica en el estado actual del recurso. HTTP 409. */
abstract class InvalidState extends DomainError {}
