<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Fraud;
use App\Models\User;
use Illuminate\Http\Request;

class AdminDashboardController extends Controller
{
    public function index(){
        $scans=Fraud::latest()->get();
        $totalScans=$scans->count();
        $frauds = $scans->where('status', 'fraud')->count();
        $safes=$scans->where('status','safe')->count();

        $totalUsers = User::whereHas('subscriptions') // Must have at least one subscription
            ->where(function ($query) {
                $query->whereHas('subscriptions', function ($subQuery) {
                    $subQuery->where('stripe_status', 'active'); // Active subscriptions
                });
                // ->orWhereHas('subscriptions', function ($subQuery) {
                //     $subQuery->where('stripe_status', '!=', 'active'); // Expired or canceled subscriptions
                // });
            })
            ->where(function ($query) {
                $query->whereNull('trial_ends_at') // No trial set
                    ->orWhere('trial_ends_at', '<', now()); // OR trial expired
            })
            ->count();
        $data=[
            'totalScans'=>$totalScans,
            'totalFrauds'=>$frauds,
            'totalSafes'=>$safes,
            'totalActiveUsers'=>$totalUsers,
            'scansFiles'=>$scans,
        ];

        return $data;
    }
}
