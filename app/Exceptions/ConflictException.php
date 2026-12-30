<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Contracts\Debug\ShouldntReport;

class ConflictException extends DomainException implements ShouldntReport {}
