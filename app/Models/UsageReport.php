<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $tenant_id
 * @property string $month
 * @property array<string, mixed> $totals
 */
#[Fillable(['month', 'totals'])]
class UsageReport extends Model
{
    use BelongsToTenant, HasUlids;

    protected function casts(): array
    {
        return ['totals' => 'array'];
    }
}
