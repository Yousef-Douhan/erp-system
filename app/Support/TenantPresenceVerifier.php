<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\DatabasePresenceVerifier;

/**
 * قاعدة التحقق exists:table,id لا تمر على الـ Global Scope، فكانت تقبل رقم سجل من صيدلية أخرى.
 * هنا يُقصر البحث بعمود id على سجلات صيدلية المستخدم (كل فروعها؛ قيد الفرع تفرضه الموديلات).
 */
class TenantPresenceVerifier extends DatabasePresenceVerifier
{
    private const BY_ORG = ['accounts', 'branches', 'brands', 'categories', 'customers', 'products', 'suppliers', 'units'];

    public function getCount($collection, $column, $value, $excludeId = null, $idColumn = null, array $extra = [])
    {
        if ($column !== 'id' || $excludeId !== null || !Tenancy::active()) {
            return parent::getCount($collection, $column, $value, $excludeId, $idColumn, $extra);
        }

        $query = $this->table($collection)->where($column, '=', $value);

        return $this->addConditions($this->limit($query, $collection), $extra)->count();
    }

    public function getMultiCount($collection, $column, array $values, array $extra = [])
    {
        if ($column !== 'id' || !Tenancy::active()) {
            return parent::getMultiCount($collection, $column, $values, $extra);
        }

        $query = $this->table($collection)->whereIn($column, $values);

        return $this->addConditions($this->limit($query, $collection), $extra)->distinct()->count($column);
    }

    private function limit($query, string $table)
    {
        $org = Tenancy::orgId() ?? 0;
        $branches = Tenancy::orgBranchIds() ?: [0];

        return match (true) {
            $table === 'organizations' => $query->where('id', $org),
            in_array($table, self::BY_ORG, true) => $query->where('organization_id', $org),
            in_array($table, ['cash_registers', 'warehouses'], true) => $query->whereIn('branch_id', $branches),
            $table === 'product_batches' => $query->whereIn('warehouse_id', DB::table('warehouses')->whereIn('branch_id', $branches)->select('id')),
            $table === 'prescriptions' => $query->whereIn('customer_id', DB::table('customers')->where('organization_id', $org)->select('id')),
            default => $query,
        };
    }
}
