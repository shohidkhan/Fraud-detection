<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

class CheckFileScanResultJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public $scan;
    public function __construct($scan)
    {
        $this->scan = $scan;
    }


    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $baseUrl= config('services.fraud_detection.base_url');
        $apiKey = config('services.fraud_detection.api_key');

        // sleep(15);

        $response=Http::withHeaders([
            'x-apikey' => $apiKey,
        ])->get($baseUrl.'analyses/'.$this->scan->analysis_id);

        $data= $response->json();
        $attributes=$data['data']['attributes'];
        $status= $attributes['status'];

        if($status !== 'completed'){
            self::dispatch($this->scan)->delay(now()->addSeconds(10));
            return;
        }

        $stats = $attributes['stats'];
        $malicious = $stats['malicious'] ?? 0;
        $suspicious = $stats['suspicious'] ?? 0;
        $riskScore = $malicious + $suspicious;
        $this->scan->update([
            'status' => $riskScore > 0 ? 'fraud':'safe',
            'risk_score' => $riskScore,
        ]);
    }
}
