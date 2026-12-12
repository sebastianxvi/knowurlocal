<?php

namespace Database\Seeders;

use App\Models\Agency;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TemporaryAgencyEvaluationSeeder extends Seeder
{
    /**
     * Synthetic DOLE evaluation data for local presentation and analytics.
     * These comments and ratings are fictional and must not be presented as
     * genuine citizen feedback.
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

        // Offsets are calendar days before today; today's entries use minutes
        // before the seeder runs so none are accidentally dated in the future.
        $reviews = [
            ['days_ago' => 6, 'time' => '09:14', 'rating' => 4, 'comment' => 'The staff explained the documents needed for employment assistance and directed me to the right contact. I waited longer than expected, but the guidance was clear.'],
            ['days_ago' => 6, 'time' => '11:42', 'rating' => 5, 'comment' => 'I asked about the TUPAD requirements and got a straightforward explanation of eligibility and next steps. The staff were patient with my questions.'],
            ['days_ago' => 6, 'time' => '14:06', 'rating' => 3, 'comment' => 'The staff were courteous and gave useful information about a labor concern. I needed to clarify one requirement afterward, so a printed checklist would help.'],
            ['days_ago' => 6, 'time' => '16:28', 'rating' => 4, 'comment' => 'I was referred to the right person for my concern and told how to follow up. The office was busy, but the process was orderly.'],

            ['days_ago' => 5, 'time' => '08:37', 'rating' => 4, 'comment' => 'My employment assistance inquiry was handled politely. I got the list of documents to prepare, though the waiting area could be more comfortable.'],
            ['days_ago' => 5, 'time' => '11:18', 'rating' => 4, 'comment' => 'I asked about a worker concern and received practical advice on the proper next step. It took a while to speak with someone, but the answer was helpful.'],
            ['days_ago' => 5, 'time' => '14:02', 'rating' => 5, 'comment' => 'The staff were welcoming and explained the available livelihood assistance clearly. I left with a better idea of which requirements to prepare.'],
            ['days_ago' => 5, 'time' => '16:12', 'rating' => 3, 'comment' => 'The office gave me a useful referral about local job opportunities. The first instructions were a little general, so I had to ask follow-up questions.'],

            ['days_ago' => 4, 'time' => '09:02', 'rating' => 4, 'comment' => 'I confirmed the documents for my employment concern in one visit. Staff were respectful and the queue moved at a steady pace.'],
            ['days_ago' => 4, 'time' => '10:55', 'rating' => 4, 'comment' => 'The guidance on filing a labor-related concern was clear and professional. A longer waiting time kept this from being a five-star visit.'],
            ['days_ago' => 4, 'time' => '13:27', 'rating' => 5, 'comment' => 'I received clear information about the next steps and where to bring my documents. The staff checked that I understood the process.'],
            ['days_ago' => 4, 'time' => '14:52', 'rating' => 4, 'comment' => 'I got helpful information about employment assistance and was directed to the appropriate office. It would be useful to post the current requirements near the entrance.'],
            ['days_ago' => 4, 'time' => '16:14', 'rating' => 4, 'comment' => 'My questions about job-seeking assistance were answered clearly. The staff were approachable and helped me understand where to follow up.'],

            ['days_ago' => 3, 'time' => '08:49', 'rating' => 5, 'comment' => 'The staff treated me respectfully and listened to my concern. I received the right referral, and the next steps were easy to understand.'],
            ['days_ago' => 3, 'time' => '11:31', 'rating' => 3, 'comment' => 'I received useful guidance about a workplace issue. I needed a second visit to complete the process, but the staff were courteous.'],
            ['days_ago' => 3, 'time' => '13:44', 'rating' => 4, 'comment' => 'I asked for guidance on a labor concern and was told which steps to take next. The explanation was useful, though the wait was longer than expected.'],
            ['days_ago' => 3, 'time' => '16:03', 'rating' => 4, 'comment' => 'The employment program requirements were explained in a way I could follow. A simple checklist for applicants would make the process even easier.'],

            ['days_ago' => 2, 'time' => '09:21', 'rating' => 4, 'comment' => 'I received a helpful referral for my inquiry and clear directions on what to bring. The visit went smoothly once I reached the correct desk.'],
            ['days_ago' => 2, 'time' => '12:04', 'rating' => 5, 'comment' => 'The staff were patient when explaining the requirements and answered my questions directly. The process felt organized.'],
            ['days_ago' => 2, 'time' => '15:17', 'rating' => 3, 'comment' => 'I got courteous assistance with my labor concern. Some details about follow-up timing were unclear, so I had to confirm them by phone.'],
            ['days_ago' => 2, 'time' => '16:35', 'rating' => 4, 'comment' => 'The staff explained where to submit my documents and what to expect afterward. The office was closing soon, but they still answered my questions.'],

            ['days_ago' => 1, 'time' => '08:26', 'rating' => 4, 'comment' => 'I asked about the documents for employment support and received a clear list. There was a queue, but the staff handled it calmly.'],
            ['days_ago' => 1, 'time' => '10:39', 'rating' => 5, 'comment' => 'The staff were helpful and respectful, and they made the steps for my inquiry easy to understand. I had a positive experience.'],
            ['days_ago' => 1, 'time' => '13:08', 'rating' => 4, 'comment' => 'My concern was directed to the right person, and I was given practical next steps. The service was good, although I waited a bit.'],
            ['days_ago' => 1, 'time' => '15:32', 'rating' => 3, 'comment' => 'The information I received was useful and the staff were polite. Clearer instructions about which form to complete first would help.'],
            ['days_ago' => 1, 'time' => '16:21', 'rating' => 4, 'comment' => 'I was given a useful referral about a worker concern and knew what documents to prepare afterward. The office was busy but orderly.'],

            ['minutes_ago' => 470, 'rating' => 5, 'comment' => 'I inquired about available employment assistance and got clear guidance on where to follow up. The staff were courteous throughout.'],
            ['minutes_ago' => 285, 'rating' => 4, 'comment' => 'The requirements for my inquiry were explained clearly. I needed to wait for assistance, but the staff answered my questions patiently.'],
            ['minutes_ago' => 155, 'rating' => 3, 'comment' => 'I received a helpful referral for my labor-related concern. Follow-up instructions could be clearer, but the staff were respectful.'],
            ['minutes_ago' => 45, 'rating' => 5, 'comment' => 'I got friendly guidance about the program requirements and where to submit my documents. Overall, the instructions were easy to follow.'],
        ];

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
        $result = DB::transaction(function () use ($agency, $demoUserEmails, $reviews, $users, $now) {
            $inserted = 0;
            $skippedExisting = 0;
            $missingUsers = 0;

            foreach ($reviews as $index => $review) {
                $user = $users->get($demoUserEmails[$index] ?? '');
                if (!$user) {
                    $missingUsers++;
                    continue;
                }

                // Check the raw table so a previous soft-deleted evaluation is
                // also left untouched when this temporary seeder runs again.
                $evaluationExists = DB::table('agency_evaluations')
                    ->where('agency_id', $agency->id)
                    ->where('user_id', $user->id)
                    ->exists();

                if ($evaluationExists) {
                    $skippedExisting++;
                    continue;
                }

                if (isset($review['minutes_ago'])) {
                    $evaluatedAt = $now->copy()->subMinutes((int) $review['minutes_ago']);
                } else {
                    [$hour, $minute] = array_map('intval', explode(':', $review['time']));
                    $evaluatedAt = $now->copy()
                        ->startOfDay()
                        ->subDays((int) $review['days_ago'])
                        ->setTime($hour, $minute);
                }

                DB::table('agency_evaluations')->insert([
                    'agency_id' => $agency->id,
                    'user_id' => $user->id,
                    'rating' => $review['rating'],
                    'comment' => $review['comment'],
                    'status' => 'published',
                    'keep_identity_hidden' => true,
                    'created_at' => $evaluatedAt,
                    'updated_at' => $evaluatedAt,
                ]);

                $inserted++;
            }

            return compact('inserted', 'skippedExisting', 'missingUsers');
        });

        $this->command?->info('Temporary DOLE evaluation seeder completed.');
        $this->command?->info("Inserted: {$result['inserted']}");
        $this->command?->info("Skipped (evaluation already exists): {$result['skippedExisting']}");
        if ($result['missingUsers'] > 0) {
            $this->command?->warn("Skipped (temporary user account not found): {$result['missingUsers']}");
        }
        $this->command?->warn(
            'Ratings and comments are synthetic presentation data, not genuine citizen feedback.'
        );
    }
}
