<?php

namespace App\Http\Controllers\Api\Scan;

use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

class EmailScanningController extends Controller
{
    use ApiResponse;

    public function scanEmail(Request $request){
        $validator = Validator::make($request->all(),[
            'email_body' => 'required|string',
            // 'email_header' => 'required|text',
        ]);

        if($validator->fails()){
            return $this->error([],$validator->errors()->first(), 422);
        }

        $emailBody = $request->input('email_body');
        $emailHeader = $request->input('email_header');

        $systemPrompt  = "you are a cybersecurity expert. Your task is to analyze email content and determine whether the email is safe, suspicious, or malicious. Provide reasoning for your decision. Look for signs of phishing, fraud, urgency, suspicious links, or attempts to get sensitive information. Give me Risk parcentage of the email content. If the email is safe, return 'safe'. If it is suspicious, return 'suspicious'. If it is malicious, return 'malicious'. Provide a detailed analysis of the email content and any potential risks.";

         $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . config('services.fraud_detection.openai_api_key'),
            ])->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-4.1',
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $emailBody],
                ],
                'temperature' => 0.3,
            ]);




        if ($response->failed()) {
            return $this->error([], 'Failed to analyze email content. Please try again later.', 500);
        }
        return $response->json();

            // $emailHeaderAnalysis = $this->analyzeHeaders($emailHeader);
            // return $emailHeaderAnalysis;
        // if ($response->failed()) {
        //     return $this->error([], $response->errors(), 500);
        // }

        // return $emailHeaderAnalysis;

        // $data = $response->json();
        // $choices = $data['choices'] ?? [];
        // if (empty($choices)) {
        //     return $this->error([], 'No response from AI', 500);
        // }
        // $analysis = $choices[0]['message']['content'] ?? 'No analysis provided';
        // $riskLevel = 'safe';
        // if (str_contains(strtolower($analysis), 'malicious') || str_contains(strtolower($analysis), 'phishing')) {
        //     $riskLevel = 'malicious';
        // } elseif (str_contains(strtolower($analysis), 'suspicious')) {
        //     $riskLevel = 'suspicious';
        // }
        // return $this->success([
        //     'analysis' => $analysis,
        //     'risk_level' => $riskLevel,
        //     'email_header_analysis' => $emailHeaderAnalysis,
        // ],  'Email scanned successfully.', 200);
    }



//      private function analyzeHeaders($raw)
//     {
//         if (!$raw) return [];

//         $parsed = [];
//         foreach (explode("\n", $raw) as $line) {
//             if (preg_match('/^([^:]+):\s*(.+)$/', $line,$matches)) {
//                 $parsed[trim($matches[1])] = trim($matches[2]);
//             }
//         }

//         $authResults = $parsed;
// return [
//             'from'=>$authResults
//         ];
//         // Extract individual results
//         preg_match('/spf=(\w+)/', $authResults, $spfMatch);
//         preg_match('/dkim=(\w+)/', $authResults, $dkimMatch);
//         preg_match('/dmarc=(\w+)/', $authResults, $dmarcMatch);

//         // Check for spoofing risk
//         $from = $parsed['From'] ?? '';
//         $returnPath = $parsed['Return-Path'] ?? '';

//         return [
//             'from'=>$spfMatch
//         ];
//         // if(str_contains($from, $returnPath))
//         // {
//         //     r
//         // }
//         $spoofRisk = null;

//         if ($from && $returnPath && !str_contains($from, $returnPath)) {
//             $spoofRisk = 'From and Return-Path domains do not match. Possible spoofing.';
//         }

//         // Try to extract sender IP from Received
//         $received = $parsed['Received'] ?? '';
//         preg_match('/\[(\d{1,3}(?:\.\d{1,3}){3})\]/', $received, $ipMatch);

//         // If no IP found, try to extract from X-Originating-IP

//         $geoLocation=$this->geoLocateIP($ipMatch[1] ?? '');
//         return [
//             'From' => $from,
//             'Reply-To' => $parsed['Reply-To'] ?? null,
//             'Return-Path' => $returnPath,
//             'X-Mailer' => $parsed['X-Mailer'] ?? null,
//             'Message-ID' => $parsed['Message-ID'] ?? null,
//             'SPF_Result' => $spfMatch[1] ?? 'not found',
//             'DKIM_Result' => $dkimMatch[1] ?? 'not found',
//             'DMARC_Result' => $dmarcMatch[1] ?? 'not found',
//             'Spoofing_Risk' => $spoofRisk,
//             'Sender_IP' => $ipMatch[1] ?? 'not found',
//             'Geo_Location' => $geoLocation ?: 'not found',
//         ];
//     }



//     private function geoLocateIP($ip)
//     {
//         $response = Http::get("https://ipinfo.io/{$ip}/json");
//         return $response->successful() ? $response->json() : [];
//     }
}
