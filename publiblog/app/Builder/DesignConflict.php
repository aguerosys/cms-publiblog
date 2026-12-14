<?php

namespace App\Builder;

use RuntimeException;

/** El borrador cambió desde que se abrió el editor (otra pestaña u otra persona). */
class DesignConflict extends RuntimeException
{
}
