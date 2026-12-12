<?php

namespace Database\Seeders;

use App\Models\Agency;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TemporarySupportRequestSeeder extends Seeder
{
    /**
     * Synthetic DOLE citizen-ticket data for local presentation and analytics.
     * The questions are fictional and must not be represented as real requests.
     */
    public function run(): void
    {
        $agency = Agency::query()
            ->where('agency_abbreviation', 'DOLE')
            ->where('agency_name', 'like', 'Department of Labor and Employment%')
            ->first();

        if (!$agency) {
            $this->command?->error(
                'DOLE was not found. Run TemporaryAgencySeeder before this seeder.'
            );
            return;
        }

        // Keep this list aligned with the synthetic accounts in TemporaryUserSeeder.
        $demoUserEmails = [
            'alyssamae.villanueva28@gmail.com',
            'joshua.miguel.reyes17@gmail.com',
            'camille.andrea.mendoza@gmail.com',
            'rafael.luis.santos91@yahoo.com',
            'beapatricia.delacruz@gmail.com',
            'nathaniel.bautista24@outlook.com',
            'katrinajoy.navarro@gmail.com',
            'markanthony.garcia82@gmail.com',
            'danica.faith.ramos@gmail.com',
            'paolo.enrique.fernandez@gmail.com',
            'jasmine.nicole.castillo@yahoo.com',
            'johncarlo.aquino19@gmail.com',
            'trishamae.flores@gmail.com',
            'angelo.manalo07@outlook.com',
            'marygrace.rivera@gmail.com',
            'christian.paulo.gonzales@gmail.com',
            'nicole.anne.torres26@gmail.com',
            'francisgabriel.lim@gmail.com',
            'mikaela.rose.soriano@yahoo.com',
            'jared.domingo15@gmail.com',
            'christinejoy.mercado@gmail.com',
            'kevin.mark.ocampo@gmail.com',
            'angelica.panganiban08@outlook.com',
            'renzpatrick.alvarez@gmail.com',
            'shaira.louise.gutierrez@gmail.com',
            'miguel.angelo.padilla@gmail.com',
            'precious.anne.manansala@yahoo.com',
            'gabriel.soriano32@gmail.com',
            'erikamae.cabrera@gmail.com',
            'luismiguel.dizon21@gmail.com',
        ];

        // Dates are distributed across the current 7-day dashboard window.
        // Several related concerns use different Taglish wording; a few pairs
        // differ only in punctuation to exercise the current exact-normalized
        // repeated-question grouping as well.
        $tickets = [
            ['days_ago' => 6, 'time' => '09:18', 'question' => 'Ano po requirements para makapag-apply sa TUPAD?'],
            ['days_ago' => 6, 'time' => '11:42', 'question' => 'Paano po mag-file ng SEnA Request for Assistance?'],
            ['days_ago' => 6, 'time' => '14:05', 'question' => 'Hindi po naibigay ang final pay ko, saan ako puwedeng magreklamo?'],
            ['days_ago' => 6, 'time' => '16:22', 'question' => 'May job fair po ba sa San Jose at paano mag-register?'],

            ['days_ago' => 5, 'time' => '08:41', 'question' => 'Ano po requirements para makapag-apply sa TUPAD.'],
            ['days_ago' => 5, 'time' => '10:53', 'question' => 'Sino po ba ang qualified sa TUPAD at ano ang requirements na kailangang dalhin?'],
            ['days_ago' => 5, 'time' => '13:16', 'question' => 'May problema po ako sa employer, saan ako lalapit para magpa-assist?'],
            ['days_ago' => 5, 'time' => '15:47', 'question' => 'Ano po ang gagawin kapag hindi pa binibigay ng dati kong employer ang last pay ko?'],

            ['days_ago' => 4, 'time' => '08:50', 'question' => 'May job fair po ba sa San Jose at paano mag-register'],
            ['days_ago' => 4, 'time' => '10:12', 'question' => 'Paano po magpa-lista sa TUPAD program dito sa Occidental Mindoro?'],
            ['days_ago' => 4, 'time' => '12:34', 'question' => 'Anong documents po ang kailangan kung magrereklamo sa DOLE?'],
            ['days_ago' => 4, 'time' => '14:29', 'question' => 'Kulang po ang sahod na natanggap ko, saan puwedeng humingi ng tulong?'],
            ['days_ago' => 4, 'time' => '16:18', 'question' => 'Paano po makahingi ng referral sa local job openings?'],

            ['days_ago' => 3, 'time' => '08:37', 'question' => 'Paano po mag-file ng SEnA Request for Assistance'],
            ['days_ago' => 3, 'time' => '10:48', 'question' => 'May TUPAD po ba para sa walang trabaho? Saan po puwedeng magtanong?'],
            ['days_ago' => 3, 'time' => '13:22', 'question' => 'Paano po mag-file ng request for assistance tungkol sa labor concern?'],
            ['days_ago' => 3, 'time' => '16:06', 'question' => 'Hindi po ako nabayaran sa overtime, paano po magreklamo?'],

            ['days_ago' => 2, 'time' => '09:25', 'question' => 'Kailangan po ba ng barangay certificate para makapag-TUPAD?'],
            ['days_ago' => 2, 'time' => '11:36', 'question' => 'Hindi po naibigay ang final pay ko saan ako puwedeng magreklamo.'],
            ['days_ago' => 2, 'time' => '14:12', 'question' => 'May job fair po ba sa San Jose at paano mag-register?'],
            ['days_ago' => 2, 'time' => '16:31', 'question' => 'Kailan po ulit magbubukas ang TUPAD application sa San Jose?'],

            ['days_ago' => 1, 'time' => '08:33', 'question' => 'Paano po kung hindi sumipot sa usapan yung employer sa SEnA?'],
            ['days_ago' => 1, 'time' => '10:55', 'question' => 'Hindi po naibigay ang final pay ko, saan ako puwedeng magreklamo?'],
            ['days_ago' => 1, 'time' => '13:19', 'question' => 'Paano malalaman kung pasok ako sa TUPAD at kailan ang application?'],
            ['days_ago' => 1, 'time' => '15:04', 'question' => 'Saan po puwedeng mag-apply ng trabaho dito sa Occidental Mindoro?'],
            ['days_ago' => 1, 'time' => '16:42', 'question' => 'Pwede po ba i-report sa DOLE yung hindi bayad na mga araw na pinasok ko?'],

            ['minutes_ago' => 470, 'question' => 'Ano-ano po ang kailangang ipasa para makasali sa TUPAD?'],
            ['minutes_ago' => 285, 'question' => 'Gaano po katagal ang SEnA bago magkaroon ng kasunduan?'],
            ['minutes_ago' => 135, 'question' => 'May programa po ba ang DOLE para sa mga naghahanap ng trabaho?'],
            ['minutes_ago' => 35, 'question' => 'Ano po ang requirements para makasali sa job fair ng DOLE?'],
        ];

        if (count($demoUserEmails) !== count($tickets)) {
            $this->command?->error(
                'The temporary user list and ticket data are out of sync. No tickets were inserted.'
            );
            return;
        }

        $users = User::query()
            ->where('role', 'user')
            ->whereIn('email', $demoUserEmails)
            ->get(['id', 'email'])
            ->keyBy('email');

        if ($users->isEmpty()) {
            $this->command?->error(
                'No TemporaryUserSeeder accounts were found. Run TemporaryUserSeeder first.'
            );
            return;
        }

        $now = now();
        $result = DB::transaction(function () use ($agency, $demoUserEmails, $tickets, $users, $now) {
            $inserted = 0;
            $skippedExisting = 0;
            $missingUsers = 0;

            foreach ($tickets as $index => $ticket) {
                $user = $users->get($demoUserEmails[$index]);
                if (!$user) {
                    $missingUsers++;
                    continue;
                }

                // Check the raw table so reruns also respect soft-deleted tickets.
                $ticketExists = DB::table('support_requests')
                    ->where('agency_id', $agency->id)
                    ->where('user_id', $user->id)
                    ->where('question', $ticket['question'])
                    ->exists();

                if ($ticketExists) {
                    $skippedExisting++;
                    continue;
                }

                if (isset($ticket['minutes_ago'])) {
                    $submittedAt = $now->copy()->subMinutes((int) $ticket['minutes_ago']);
                } else {
                    [$hour, $minute] = array_map('intval', explode(':', $ticket['time']));
                    $submittedAt = $now->copy()
                        ->startOfDay()
                        ->subDays((int) $ticket['days_ago'])
                        ->setTime($hour, $minute);
                }

                DB::table('support_requests')->insert([
                    'user_id' => $user->id,
                    'agency_id' => $agency->id,
                    'question' => $ticket['question'],
                    'status' => 'pending',
                    'citizen_activity_at' => $submittedAt,
                    'created_at' => $submittedAt,
                    'updated_at' => $submittedAt,
                ]);

                $inserted++;
            }

            return compact('inserted', 'skippedExisting', 'missingUsers');
        });

        $this->command?->info('Temporary DOLE support request seeder completed.');
        $this->command?->info("Inserted: {$result['inserted']}");
        $this->command?->info("Skipped (matching ticket already exists): {$result['skippedExisting']}");
        if ($result['missingUsers'] > 0) {
            $this->command?->warn("Skipped (temporary user account not found): {$result['missingUsers']}");
        }
        $this->command?->warn(
            'Questions are synthetic presentation data, not real citizen requests.'
        );
    }
}
