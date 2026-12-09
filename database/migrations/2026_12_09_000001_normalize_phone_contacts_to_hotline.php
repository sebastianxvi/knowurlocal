<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Reclassify legacy Phone contacts as Hotline and remove the old type.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $phoneTypeId = DB::table('contact_types')
                ->where('slug', 'phone')
                ->value('id');

            if (!$phoneTypeId) {
                return;
            }

            $now = now();
            $hotlineTypeId = DB::table('contact_types')
                ->where('slug', 'hotline')
                ->value('id');

            if (!$hotlineTypeId) {
                $hotlineTypeId = DB::table('contact_types')->insertGetId([
                    'name' => 'Hotline',
                    'slug' => 'hotline',
                    'is_active' => true,
                    'sort_order' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('contact_types')
                    ->where('id', $hotlineTypeId)
                    ->update([
                        'name' => 'Hotline',
                        'is_active' => true,
                        'sort_order' => 1,
                        'updated_at' => $now,
                    ]);
            }

            $legacyPhoneContacts = DB::table('agency_contacts')
                ->where('contact_type_id', $phoneTypeId)
                ->orderBy('agency_id')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id', 'agency_id', 'is_primary']);

            $phonePrimaryIdsToRetain = [];

            foreach ($legacyPhoneContacts->groupBy('agency_id') as $agencyId => $contacts) {
                $hasHotlinePrimary = DB::table('agency_contacts')
                    ->where('agency_id', $agencyId)
                    ->where('contact_type_id', $hotlineTypeId)
                    ->where('is_primary', true)
                    ->exists();

                if (!$hasHotlinePrimary) {
                    $legacyPrimary = $contacts->first(
                        fn ($contact) => (bool) $contact->is_primary
                    );

                    if ($legacyPrimary) {
                        $phonePrimaryIdsToRetain[] = $legacyPrimary->id;
                    }
                }
            }

            DB::table('agency_contacts')
                ->where('contact_type_id', $phoneTypeId)
                ->update([
                    'contact_type_id' => $hotlineTypeId,
                    'is_primary' => false,
                    'updated_at' => $now,
                ]);

            if ($phonePrimaryIdsToRetain !== []) {
                DB::table('agency_contacts')
                    ->whereIn('id', $phonePrimaryIdsToRetain)
                    ->update([
                        'is_primary' => true,
                        'updated_at' => $now,
                    ]);
            }

            DB::table('contact_types')
                ->where('id', $phoneTypeId)
                ->delete();
        });
    }

    /**
     * Restore the legacy option if this migration is rolled back.
     *
     * Existing contacts remain classified as Hotline; restoring their former
     * types would require guessing which Hotline contacts were previously Phone.
     */
    public function down(): void
    {
        $now = now();
        $phoneTypeId = DB::table('contact_types')
            ->where('slug', 'phone')
            ->value('id');

        if ($phoneTypeId) {
            DB::table('contact_types')
                ->where('id', $phoneTypeId)
                ->update([
                    'name' => 'Phone',
                    'is_active' => true,
                    'sort_order' => 6,
                    'updated_at' => $now,
                ]);

            return;
        }

        DB::table('contact_types')->insert([
            'name' => 'Phone',
            'slug' => 'phone',
            'is_active' => true,
            'sort_order' => 6,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
