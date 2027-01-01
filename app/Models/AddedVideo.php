<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A video that was added to a playlist. Kept so it isn't added again when it
 * shows up as new a second time, e.g. with a later publish time.
 */
class AddedVideo extends Model
{
    protected $fillable = ['video_id'];
}
