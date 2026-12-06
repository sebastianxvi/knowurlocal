<?php

namespace App\Http\Controllers;

use App\Models\ChatbotLog;
use Illuminate\Http\Request;
use Carbon\Carbon;

class ChatbotLogController extends Controller
{
    /**
     * Display chatbot interaction logs.
     */
    public function index(Request $request)
    {
        /*
         * Bound all filters before they reach the query builder.
         * This prevents oversized search payloads and invalid date input.
         */
        $request->validate([
            'sort' => ['nullable', 'in:asc,desc'],
            'outcome' => ['nullable', 'string', 'alpha_dash', 'max:40'],
            'match_method' => ['nullable', 'string', 'alpha_dash', 'max:40'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        /*
         * 🔒 SORT SECURITY
         *
         * Only allow known sort directions.
         * Never pass arbitrary request input directly
         * into orderBy().
         */
        $sort = $request->get('sort', 'desc');

        $sort = in_array($sort, ['asc', 'desc'], true)
            ? $sort
            : 'desc';


        /*
         * 🔧 BASE QUERY
         *
         * Eager-load related records so the Blade view
         * does not repeatedly query the database for
         * every row.
         */
        $query = ChatbotLog::with([
            'user',
            'agency',
            'faq',
            'faqVersion',
        ])->orderBy('created_at', $sort);


        /*
         * 🔍 FILTER: OUTCOME
         *
         * Examples:
         * answered
         * fallback
         * greeting
         * thanks
         * irrelevant
         * clarification
         * wrong_agency
         */
        if ($request->filled('outcome')) {
            $query->where('outcome', $request->outcome);
        }


        /*
         * 🔍 FILTER: MATCH METHOD
         *
         * Only FAQ-answering interactions have
         * a meaningful matching method.
         */
        if ($request->filled('match_method')) {
            $query->where(
                'match_method',
                $request->match_method
            );
        }


        /*
         * 🔍 FILTER: DATE
         *
         * whereDate() ensures the filter only compares
         * the calendar date and ignores the time portion.
         */
        if ($request->filled('date')) {
            $date = Carbon::createFromFormat(
                'Y-m-d',
                $request->date
            );

            $query->whereBetween(
                'created_at',
                [
                    $date->copy()->startOfDay(),
                    $date->copy()->endOfDay(),
                ]
            );
        }


        /*
         * 🔍 SEARCH
         *
         * Search across:
         *
         * - Question
         * - Answer
         * - User name
         * - Agency name
         * - FAQ question
         */
        if ($request->filled('search')) {

            /*
             * trim() removes unnecessary whitespace
             * from the user's search input.
             */
            $search = trim($request->search);

            if ($search !== '') {

                $query->where(function ($q) use ($search) {

                    /*
                     * QUESTION
                     */
                    $q->where(
                        'question',
                        'LIKE',
                        "%{$search}%"
                    )

                    /*
                     * ANSWER
                     */
                    ->orWhere(
                        'answer',
                        'LIKE',
                        "%{$search}%"
                    )
                    ->orWhere('outcome', 'LIKE', "%{$search}%")
                    ->orWhere('match_method', 'LIKE', "%{$search}%")
                    ->orWhere('response_language', 'LIKE', "%{$search}%")

                    /*
                     * USER NAME
                     */
                    ->orWhereHas('user', function ($userQuery) use ($search) {

                        $userQuery
                            ->where(
                                'first_name',
                                'LIKE',
                                "%{$search}%"
                            )
                            ->orWhere(
                                'last_name',
                                'LIKE',
                                "%{$search}%"
                            )
                            ->orWhere(
                                'email',
                                'LIKE',
                                "%{$search}%"
                            );
                    })

                    /*
                     * AGENCY NAME
                     */
                    ->orWhereHas('agency', function ($agencyQuery) use ($search) {

                        $agencyQuery
                            ->where('agency_name', 'LIKE', "%{$search}%")
                            ->orWhere('agency_abbreviation', 'LIKE', "%{$search}%");
                    })

                    /*
                     * FAQ QUESTION
                     */
                    ->orWhereHas('faq', function ($faqQuery) use ($search) {

                        $faqQuery->where(
                            'question',
                            'LIKE',
                            "%{$search}%"
                        );
                    })

                    /*
                     * HISTORICAL FAQ VERSION
                     *
                     * A chatbot log points to the exact published response
                     * generation that was shown to the user. Searching the
                     * current FAQ alone can miss older wording after an admin
                     * publishes a new version.
                     */
                    ->orWhereHas('faqVersion', function ($versionQuery) use ($search) {
                        $versionQuery
                            ->where('question', 'LIKE', "%{$search}%")
                            ->orWhere('answer', 'LIKE', "%{$search}%")
                            ->orWhere('keywords', 'LIKE', "%{$search}%");
                    });
                });
            }
        }


        /*
         * 📊 AVAILABLE OUTCOMES
         *
         * Used by the filter dropdown in the Blade view.
         *
         * These values stay in sync with outcomes written by the chatbot.
         */
        /*
         * 📊 AVAILABLE MATCH METHODS
         *
         * Used by the second filter dropdown.
         */
        $availableOutcomes = ChatbotLog::query()
            ->whereNotNull('outcome')
            ->where('outcome', '<>', '')
            ->distinct()
            ->orderBy('outcome')
            ->pluck('outcome');

        $availableMatchMethods = ChatbotLog::query()
            ->whereNotNull('match_method')
            ->where('match_method', '<>', '')
            ->distinct()
            ->orderBy('match_method')
            ->pluck('match_method');


        /*
         * 📅 AVAILABLE DATES
         *
         * Provides recent dates that actually contain
         * chatbot interactions.
         */
        $availableDates = ChatbotLog::selectRaw(
            'DATE(created_at) as date'
        )
            ->distinct()
            ->orderByDesc('date')
            ->limit(15)
            ->pluck('date');


        /*
         * 📄 PAGINATION
         *
         * withQueryString() preserves filters and search
         * parameters while navigating between pages.
         */
        $logs = $query
            ->paginate(10)
            ->withQueryString();


        /*
         * 📤 SEND DATA TO THE VIEW
         */
        return view('admin.chatbotlogs', compact(
            'logs',
            'availableOutcomes',
            'availableMatchMethods',
            'availableDates'
        ));
    }
}
