<?php

namespace App\Http\Controllers;

use App\Support\Databases;
use Illuminate\View\View;

class HomeController extends Controller
{
    public const DISTRICTS = ['Melaka Tengah', 'Alor Gajah', 'Jasin'];

    public function __invoke(): View
    {
        [$stats, $statsError] = Databases::attempt('reports', function ($db) {
            $since = now()->subDays(30);
            $yearAgo = now()->subYear();

            $districts = [];
            foreach (self::DISTRICTS as $district) {
                $districts[$district] = $db->table('ACCIDENT_REPORT as r')
                    ->join('ACCIDENT_LOCATION as l', 'l.report_id', '=', 'r.report_id')
                    ->where('r.status', 'Verified')
                    ->where('r.date_submitted', '>=', $yearAgo)
                    ->where('l.location_description', 'like', '%'.$district)
                    ->count();
            }

            return [
                'received' => $db->table('ACCIDENT_REPORT')->where('date_submitted', '>=', $since)->count(),
                'verified' => $db->table('ACCIDENT_REPORT')->where('date_submitted', '>=', $since)->where('status', 'Verified')->count(),
                'pending' => $db->table('ACCIDENT_REPORT')->where('status', 'Pending')->count(),
                'districts' => $districts,
            ];
        });

        return view('home', compact('stats', 'statsError'));
    }
}
