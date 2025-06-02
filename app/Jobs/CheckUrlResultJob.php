<?php

namespace App\Jobs;

use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class CheckUrlResultJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */

     private $scanUrl;
    public function __construct($scanUrl)
    {
        $this->scanUrl = $scanUrl;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $baseUrl= config('services.fraud_detection.base_url');
        $apiKey = config('services.fraud_detection.api_key');

        sleep(15);

        $response=Http::withHeaders([
            'x-apikey' => $apiKey,
        ])->get($baseUrl.'analyses/'.$this->scanUrl->analysis_id);

        $data= $response->json();
        $attributes=$data['data']['attributes'];
        $status= $attributes['status'];

        if($status !== 'completed'){
            self::dispatch($this->scanUrl)->delay(now()->addSeconds(3));
            return;
        }

        $stats = $attributes['stats'];
        $malicious = $stats['malicious'] ?? 0;
        $suspicious = $stats['suspicious'] ?? 0;
        $riskScore = $malicious + $suspicious;
        $this->scanUrl->update([
            'status' => $riskScore > 0 ? 'fraud':'safe',
            'risk_score' => $riskScore,
        ]);
    }
}
