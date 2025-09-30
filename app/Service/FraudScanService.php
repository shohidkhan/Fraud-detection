<?php

namespace App\Service;

use App\Traits\ApiResponse;
use Illuminate\Support\Facades\Http;

class FraudScanService{
use ApiResponse;
    protected $openApiKey;
    public function __construct(){
        $this->openApiKey = config('services.fraud_detection.openai_api_key');
    }


    public function fraudScan($userPrompt,$systemPrompt){
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->openApiKey,
            ])->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-4.1',
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt],
                ],
                'temperature' => 0.3,
            ]);
        if ($response->failed()) {
            return $this->error([], 'Failed to analyze email content. Please try again later.', 500);
        }
        $content = $response['choices'][0]['message'] ['content']?? '';

        return $content;
    }
}
