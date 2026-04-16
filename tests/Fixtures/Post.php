<?php

namespace Herca\ActivityLog\Tests\Fixtures;

use Herca\ActivityLog\Traits\LogActivity;
use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    use LogActivity;

    protected $table = 'posts';

    protected $guarded = [];
}
