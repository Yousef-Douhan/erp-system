<?php

namespace Database\Seeders;

/**
 * أصناف صيدلية تجريبية: نصف قائمة PharmacyProductsSeeder، لصيدلية المستخدم الحالي.
 * لا يُشغَّل من db:seed؛ يستدعيه App\Services\DemoPharmacy.
 */
class DemoProductsSeeder extends PharmacyProductsSeeder
{
    public function __construct()
    {
        // الأصناف الزوجية + كل الأدوية الخاضعة للرقابة وذات التنبيهات (لتجربة الوصفة والتنبيه)
        $this->items = array_values(array_filter(
            $this->items,
            fn ($row, $i) => $i % 2 === 0 || !empty($row[5]) || isset($this->alerts[$row[0]]),
            ARRAY_FILTER_USE_BOTH
        ));
    }
}
