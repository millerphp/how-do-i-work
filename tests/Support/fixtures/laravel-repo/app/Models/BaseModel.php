<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An in-source abstract base model — proves the extractor walks the extends chain
 * to Eloquent's Model, while itself being skipped (abstract).
 */
abstract class BaseModel extends Model
{
    //
}
