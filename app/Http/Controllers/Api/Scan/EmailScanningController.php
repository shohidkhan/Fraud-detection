<?php

namespace App\Http\Controllers\Api\Scan;

use App\Service\FraudScanService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\RequestException;
use App\Models\FraudCount;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Stripe\Product;
use Stripe\Stripe;

class EmailScanningController extends Controller
{
    use ApiResponse;

    protected $scannedContent;
    public function __construct(FraudScanService $fraudScanService){
        $this->scannedContent = $fraudScanService;
    }

    public function scanEmail(Request $request){
        $validator = Validator::make($request->all(),[
            'email_body' => 'required|string',
            // 'email_header' => 'required|text',
        ]);

        if($validator->fails()){
            return $this->error([],$validator->errors()->first(), 422);
        }

        $emailBody = $request->input('email_body');

        $user = $request->user();


        if($user->role ==  'admin'){
            $plan=Plan::where('slug','enterprise')->first();
            $fraudCount=FraudCount::create([
                'user_id'=>$user->id,
                'plan_id'=>$plan->id
            ]);

            return $this->processScanEmail($emailBody,$fraudCount);
        }

        $currentSubscription = $user->enterpriseUser ? $user->enterpriseUser->subscriptions()->latest()->first() : $user->subscriptions()->latest()->first();

        $fraudCount = FraudCount::where('user_id', $user->enterpriseUser ? $user->enterpriseUser->id : $user->id)->first();

        $plan = Plan::where(function($query) use ($fraudCount, $currentSubscription) {
            if ($fraudCount) {
                $query->where('id', $fraudCount->plan_id);
            }
            if ($currentSubscription) {
                $query->orWhere('price_id', $currentSubscription->stripe_price);
            }
        })->first();

        Stripe::setApiKey(config('services.stripe.stripe_secret'));
        $product = Product::retrieve($plan->product_id);

        $fraudCount = FraudCount::where('user_id', $user->enterpriseUser ? $user->enterpriseUser->id : $user->id)->where('plan_id', $plan->id)->first();

        // Enterprise Plan: No Limit, Check Active
        if ($plan->slug === 'enterprise') {
            return $this->processScanEmail($emailBody, $fraudCount);
        }



        // return
        if ($fraudCount->email_scan_count >= $product->metadata->email_scan_limit) {
            return $this->error([], 'You have reached  Email scan limit. Upgrade your plan.', 202);
        }



        return $this->processScanEmail($emailBody,$fraudCount);
    }


    private function extractUrls($emailBody){
        // Match all http and https links
        preg_match_all('/https?:\/\/[^\s"<]+/i', $emailBody, $matches);
        return $matches[0] ?? [];
    }


    private function checkLinkWithVirusTotal($url){
        // Validate URL
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return $this->error([], 'Invalid URL format.', 422);
        }

        if (preg_match('/^https?:\/\/(localhost|127\.0\.0\.1|192\.168\.\d+\.\d+|10\.\d+\.\d+\.\d+)/', $url)) {
            return $this->error([], 'Private or internal URLs cannot be scanned.', 422);
        }

        $apiKey = config('services.fraud_detection.api_key');
        $client = new Client();

        try {
            $submitResponse = $client->post("https://www.virustotal.com/api/v3/urls", [
                'headers' => [
                    'x-apikey' => $apiKey,
                ],
                'form_params' => [
                    'url' => $url
                ]
            ]);
        } catch (ClientException $e) {
            $response = $e->getResponse();
            $body = json_decode($response->getBody(), true);

            $message = $body['error']['message'] ?? 'Unknown error';
            $status = $response->getStatusCode();

            if ($status === 403 && $message === 'Private URL') {
                return $this->error([], 'VirusTotal rejected this URL because it is private.', 422);
            }

            return $this->error([], 'Failed to scan URL: ' . $message, 500);
        } catch (RequestException $e) {
            return $this->error([], 'Request failed: ' . $e->getMessage(), 500);
        }

        // Successful response handling below...
        $submitData = json_decode($submitResponse->getBody(), true);
        $scanId = $submitData['data']['id'];

        // Fetch report
        $reportResponse = $client->get("https://www.virustotal.com/api/v3/analyses/{$scanId}", [
            'headers' => [
                'x-apikey' => $apiKey,
            ]
        ]);
        $data = json_decode($reportResponse->getBody(), true);
        $attributes = $data['data']['attributes'] ?? [];
        $stats = $attributes['stats'];
        $riskScore = $stats['malicious'] + $stats['suspicious'];

        return [
            'url' => $url,
            'risk_score' => $riskScore,
            'malicious' => $stats['malicious'] ?? 0,
            'suspicious' => $stats['suspicious'] ?? 0,
            'safe' => $riskScore === 0,
        ];
    }


    private function analyzeEmailLinks($emailBody)
    {
        $links = $this->extractUrls($emailBody);
        // return $links;
        $suspiciousLinks = [];
        foreach ($links as $link) {
            if ($this->checkLinkWithVirusTotal($link)) {
                $suspiciousLinks[]=$this->checkLinkWithVirusTotal($link);
            }
        }
        return empty($suspiciousLinks) ? "No link provided in the email body." : $suspiciousLinks;
        // return $suspiciousLinks;
    }



    private function processScanEmail($emailBody,$fraudCount){
            $analyzedEmailLinks = $this->analyzeEmailLinks($emailBody);
        // return $analyzedEmailLinks;

        $fraudWords = [
            "advance fee", "upfront payment", "wire transfer", "cryptocurrency", "Bitcoin", "prepayment required",
            "offshore account", "Swiss bank", "numbered account", "bearer bonds", "money laundering", "cash only",
            "untraceable funds", "overpayment", "refund excess", "commission splitting", "excessive markup", "inflated costs",
            "below market rate", "too good to be true", "guaranteed returns", "emergency payment", "urgent transfer",
            "immediate funds required", "unsigned contract", "missing signatures", "photocopied documents", "expired certificates",
            "invalid license", "forged documents", "unverified credentials", "backdated agreement", "altered terms",
            "modified clauses", "confidential opportunity", "exclusive deal", "limited time offer", "email only",
            "temporary contact", "pressure tactics", "immediate decision required", "act now", "phantom drilling",
            "non-existent wells", "fictitious reserves", "unproven fields", "speculative exploration", "guaranteed production",
            "illegal extraction", "unauthorized drilling", "permit violations", "fake shipping documents", "bill of lading fraud",
            "cargo switching", "secret formula", "proprietary technology", "revolutionary process", "government connections",
            "insider information", "political contacts", "exclusive rights", "sole distributor", "monopoly agreement",
            "shell company", "nominee director", "beneficial ownership concealed", "recently incorporated", "no operating history",
            "virtual office", "related party transaction", "conflict of interest", "self-dealing", "tax haven",
            "unlicensed broker", "unregistered agent", "unauthorized representative", "previous bankruptcy", "criminal record",
            "regulatory sanctions", "regulatory violation", "sanctions breach", "embargo circumvention", "tax evasion",
            "customs fraud", "bribery", "kickback", "facilitation payment", "corrupt practices", "anti-money laundering violation",
            "suspicious activity", "penalty clauses", "liquidated damages", "forfeiture provisions", "jurisdiction shopping",
            "waiver of rights", "limitation of liability", "Ponzi scheme", "pyramid structure", "multi-level marketing",
            "identity theft", "stolen credentials", "impersonation", "phishing attempt", "social engineering", "pretexting",
            "investment scam", "advance fee fraud", "blockchain investment", "AI trading", "algorithmic investment",
            "cloud mining", "smart contract", "DeFi protocol"
        ];


        $jsonFraudWords = json_encode($fraudWords,JSON_PRETTY_PRINT);


        $systemPrompt = <<<EOT
            You are a cybersecurity and fraud detection expert.

            Your task:
            - Analyze email content and determine whether the email is safe, suspicious, or malicious.
            - Provide detailed reasoning for your decision.
            - Look for signs of phishing, fraud, urgency, suspicious links, or attempts to obtain sensitive information.
            - Highlight any fraud-related words from the provided list using <small style="color:red">fraud word</small> tags.
            - Analyze any links in the email body for suspicious or malicious content.
            - Provide a Risk percentage of the email content.

            Fraud words to detect:
            Frauds words: $jsonFraudWords

            Output rules:
            - If safe, return: "safe"
            - If suspicious, return: "suspicious"
            - If malicious, return: "malicious"
            - Include detailed analysis with reasoning, Risk percentage, and any fraud words highlighted in red.
            - Keep your output concise but thorough, covering all potential risks.

            EOT;

       $content = $this->scannedContent->fraudScan($emailBody, $systemPrompt);

        // decode HTML entities, cleanup
        $html = html_entity_decode($content);
        $html = str_replace(['\\n', '\\t', '\\r'], '', $html);
        $html = preg_replace('/\s+/', ' ', $html);
        $html = str_replace('\"', '"', $html);

        // highlight fraud words
        $html = $this->highlightFraudWords($html, $fraudWords);

        $data = [
            'links' => $analyzedEmailLinks,
            'resultContent' => $html,
        ];


        // $FraudCount=FraudCount::where('user_id',auth()->user()->id)->first();
        $fraudCount->increment('email_scan_count',1);

        //data
        return $this->success($data, 'Email content analyzed successfully.', 200);
    }

        function highlightFraudWords($text, $fraudWords) {
    foreach ($fraudWords as $word) {
        // Regex: only match the word if it's not already inside a <small ...> tag
        $pattern = '/(?<!<small style="color:red">)(' . preg_quote($word, '/') . ')(?!<\/small>)/i';
        $replacement = '<small style="color:red">$1</small>';
        $text = preg_replace($pattern, $replacement, $text);
    }
    return $text;
}



}
