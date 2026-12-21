<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\Fixtures\Package;

use Illuminate\Database\Eloquent\Model;

class PackageInvoice extends Model
{
    protected $table = 'pkg_invoices';

    protected $guarded = [];

    public $timestamps = false;
}
