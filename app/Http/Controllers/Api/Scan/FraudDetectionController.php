<?php

namespace App\Http\Controllers\Api\Scan;

use App\Service\FileScanService;
use App\Service\FraudScanService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Browsershot\Browsershot;
use Spatie\PdfToText\Pdf;
use Stripe\Stripe;
use Stripe\Product;
use App\Models\Plan;
use App\Models\Fraud;
use App\Models\FraudCount;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use App\Jobs\CheckUrlResultJob;
use Laravel\Cashier\Subscription;
use App\Http\Controllers\Controller;
use App\Jobs\CheckFileScanResultJob;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use setasign\Fpdi\Fpdi;
use Smalot\PdfParser\Parser;
use GuzzleHttp\Client;

class FraudDetectionController extends Controller
{
    use ApiResponse;

    protected $scannedContent;

    public function __construct(FraudScanService $fraudScanService){
        $this->scannedContent = $fraudScanService;
    }


    public function index(){

        $user = auth()->user();
        $scans = Fraud::where('user_id', $user->enterpriseUser ? $user->enterpriseUser->id : $user->id)->get();

        // return $scans;

        if($scans->isEmpty()){
            return $this->error([],'Not Found Data',422);
        }
        return $this->success($scans, 'All scans retrieved successfully.', 200);
    }


    public function scanFile(Request $request,FileScanService $fileScanService){
            $request->validate([
                'file' => 'required|file|mimes:pdf|max:10248',
            ]);
            $user = $request->user();


            if($user->role ==  'admin'){
                $plan=Plan::where('slug','enterprise')->first();
                $fraudCount=FraudCount::create([
                    'user_id'=>$user->id,
                    'plan_id'=>$plan->id
                ]);
                if ($request->hasFile('file')) {
                    // return "ok";
                   return $fileScanService->processFileScan($request->file('file'),$fraudCount,$this->scannedContent);
                }
            }
                $currentSubscription = $user->enterpriseUser ? $user->enterpriseUser->subscriptions()->latest()->first() : $user->subscriptions()->latest()->first();

                $fraudCount = FraudCount::where('user_id', $user->enterpriseUser ? $user->enterpriseUser->id : $user->id)->first();


                if(!$fraudCount){
                    return $this->error([],'did not found you in any fraud count table',422);
                }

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

                if(!$fraudCount){
                    return $this->error([],'Invalid data',422);
                }

                // Enterprise Plan: No Limit, Check Active
                if ($plan->slug === 'enterprise') {
                   return $fileScanService->processFileScan($request->file('file'),$fraudCount,$this->scannedContent);
                }

                // Free & Other Plans: Check Limit

                // return
                if ($fraudCount->file_scan_count >= $product->metadata->file_scan_limit) {
                    return $this->error([], 'You have reached the File scan limit. Upgrade your plan.', 422);
                }

                return $fileScanService->processFileScan($request->file('file'),$fraudCount,$this->scannedContent);

    }



    // public function scanFile(Request $request)
    // {
    //     $request->validate([
    //         'file' => 'required|file|mimes:jpg,jpeg,png,pdf,doc,docx|max:10248',
    //     ]);
    //     $user = $request->user();


    //     if($user->role ==  'admin'){
    //         $plan=Plan::where('slug','enterprise')->first();
    //         $fraudCount=FraudCount::create([
    //             'user_id'=>$user->id,
    //             'plan_id'=>$plan->id
    //         ]);



    //         if ($request->hasFile('file')) {
    //             // store file in storage/app/uploads
    //            $storedPath = $request->file('file')->store('uploads/original');
    //             $absolutePath = storage_path('app/' . $storedPath);
    //             // return $absolutePath;

    //             // if (!file_exists($absolutePath)) {
    //             //     return response()->json(['error' => 'File not found at ' . $absolutePath], 404);
    //             // }

    //             $parser = new \Smalot\PdfParser\Parser();
    //             $pdf = $parser->parseFile($absolutePath);
    //             $text = $pdf->getText();

    //             // return $text;

    //             $fraudWords =  ['fee', 'upfront payment', 'wire transfer', 'cryptocurrency', 'Bitcoin',' prepayment required', 'offshore account', 'Swiss bank', 'numbered account', 'bearer bonds', 'money laundering','cash only', 'untraceable funds', 'overpayment', 'refund excess', 'commission splitting', 'excessive markup', 'inflated costs', 'below market rate', 'too good to be true', 'guaranteed returns', 'emergency payment', 'urgent transfer', 'immediate funds required', 'unsigned contract',' missing signatures', 'photocopied documents', 'expired certificates', 'invalid license', 'forged documents', 'unverified credentials', 'backdated agreement', 'altered terms', 'modified clauses', 'confidential opportunity', 'exclusive deal', 'limited time offer', 'email only', 'temporary contact', 'pressure tactics', 'immediate decision required', 'act now', 'phantom drilling', 'non-existent wells', 'fictitious reserves', 'unproven fields', 'speculative exploration', 'guaranteed production', 'illegal extraction', 'unauthorized drilling', 'permit violations', 'fake shipping documents', 'bill of lading fraud', 'cargo switching', 'secret formula', 'proprietary technology', 'revolutionary process', 'government connections', 'insider information', 'political contacts', 'exclusive rights', 'sole distributor', 'monopoly agreement', 'shell company', 'nominee director', 'beneficial ownership concealed', 'recently incorporated', 'no operating history', 'virtual office', 'related party transaction', 'conflict of interest', 'self-dealing', 'tax haven', 'unlicensed broker', 'unregistered agent', 'unauthorized representative', 'previous bankruptcy', 'criminal record', 'regulatory sanctions', 'regulatory violation', 'sanctions breach', 'embargo circumvention', 'tax evasion', 'customs fraud', 'bribery', 'kickback', 'facilitation payment', 'corrupt practices', 'anti-money laundering violation', 'suspicious activity', 'penalty clauses', 'liquidated damages', 'forfeiture provisions', 'jurisdiction shopping', 'waiver of rights', 'limitation of liability', 'Ponzi scheme', 'pyramid structure', 'multi-level marketing', 'identity theft', 'stolen credentials', 'impersonation', 'phishing attempt', 'social engineering', 'pretexting', 'investment scam', 'advance fee fraud', 'blockchain investment', 'AI trading', 'algorithmic investment', 'cloud mining', 'smart contract', 'DeFi protocol'];

    //             $matches = [];



    //             foreach ($fraudWords as $word) {
    //                 if (stripos($text, $word) !== false) {
    //                     $matches[] = $word;
    //                 }
    //             }

    //             $newPdfPath = storage_path('app/public/highlighted.pdf');
    //             $pdf = new \setasign\Fpdi\Fpdi();
    //             $pageCount = $pdf->setSourceFile($absolutePath);

    //             for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
    //                 $tplIdx = $pdf->importPage($pageNo);
    //                 $size = $pdf->getTemplateSize($tplIdx);

    //                 $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
    //                 $pdf->useTemplate($tplIdx);

    //                 // Simple highlight box (since FPDI can't highlight text directly)
    //                 $pdf->SetFillColor(255, 255, 0); // Yellow
    //                 // $pdf->SetAlpha(0.4); // Transparency

    //                 // This won't place highlights exactly on text — proper highlighting requires PyMuPDF or API
    //                 // Instead, we'll mark top of the page if fraud words found
    //                 if (!empty($matches)) {
    //                     $pdf->Rect(10, 10, 190, 10, 'F'); // Highlight banner
    //                     $pdf->SetTextColor(0, 0, 0);
    //                     $pdf->SetFont('Helvetica', 'B', 12);
    //                     $pdf->Text(12, 17, '' . implode(', ', $matches));
    //                 }
    //             }


    //             $pdf->Output($newPdfPath, 'F');

    //             // Step 4: Store matches in DB (optional)
    //             // FraudScan::create([...]);

    //             // Step 5: Return download link
    //             return response()->json([
    //                 'matches' => $matches,
    //                 'download' => asset('storage/highlighted.pdf'),
    //             ]);

    //         }

    //         // return $this->processFileScan($request->file('file'),$fraudCount);
    //     }

    //     $currentSubscription = $user->enterpriseUser ? $user->enterpriseUser->subscriptions()->latest()->first() : $user->subscriptions()->latest()->first();

    //     $fraudCount = FraudCount::where('user_id', $user->enterpriseUser ? $user->enterpriseUser->id : $user->id)->first();


    //     if(!$fraudCount){
    //         return $this->error([],'did not found you in any fraud count table',422);
    //     }

    //     $plan = Plan::where(function($query) use ($fraudCount, $currentSubscription) {
    //         if ($fraudCount) {
    //             $query->where('id', $fraudCount->plan_id);
    //         }
    //         if ($currentSubscription) {
    //             $query->orWhere('price_id', $currentSubscription->stripe_price);
    //         }
    //     })->first();

    //     Stripe::setApiKey(config('services.stripe.stripe_secret'));
    //     $product = Product::retrieve($plan->product_id);

    //     $fraudCount = FraudCount::where('user_id', $user->enterpriseUser ? $user->enterpriseUser->id : $user->id)->where('plan_id', $plan->id)->first();

    //     if(!$fraudCount){
    //         return $this->error([],'Invalid data',422);
    //     }

    //     // Enterprise Plan: No Limit, Check Active
    //     if ($plan->slug === 'enterprise') {

    //         return $this->processFileScan($request->file('file'), $fraudCount);
    //     }

    //     // Free & Other Plans: Check Limit

    //     // return
    //     if ($fraudCount->file_scan_count >= $product->metadata->file_scan_limit) {
    //         return $this->error([], 'You have reached the File scan limit. Upgrade your plan.', 422);
    //     }



    //     return $this->processFileScan($request->file('file'),$fraudCount);

    // }


   public function scanUrl(Request $request){

        $response = Http::get('https://www.whoisxmlapi.com/whoisserver/WhoisService', [
            'apiKey' => "at_xPk1NYBDjGEdeGu5Vrb1KnZZM5xxi",
            'domainName' => 'www.creativeitinstitute.com',
            'outputFormat' => 'JSON'
        ]);

        $data = $response->json();

        // return $data;


        $validator=Validator::make($request->all(),[
            'url'=>'url|required',
        ]);

        if($validator->fails()){
            return $this->error([],$validator->errors()->first(),422);
        }

        $user = $request->user();

        if($user->role ==  'admin'){
            $plan=Plan::where('slug','enterprise')->first();
            $fraudCount=FraudCount::create([
                'user_id'=>$user->id,
                'plan_id'=>$plan->id
            ]);

            return $this->processUrlScan($request->url,$fraudCount);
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

        if(!$fraudCount){
            return $this->error([],'Invalid data',422);
        }

        // Enterprise Plan: No Limit, Check Active
        if ($plan->slug === 'enterprise') {

            return $this->processUrlScan($request->input('url'), $fraudCount);
        }

        // Free & Other Plans: Check Limit
        if ($fraudCount->url_scan_count >= $product->metadata->url_scan_limit) {
            return $this->error([], 'You have reached the URL limit. Upgrade your plan.', 422);
        }
        return $this->processUrlScan($request->input('url'), $fraudCount);
    }

    private function processUrlScan($url, $fraudCount){
        $urlScanResponse = Http::withHeaders([
            'x-apikey' => config('services.fraud_detection.api_key'),
        ])->asForm()->post(config('services.fraud_detection.base_url') . 'urls', [
            'url' => $url,
        ]);
        $user = auth()->user();

        $scanUrl = Fraud::create([
            'user_id' => $user->enterpriseUser ? $user->enterpriseUser->id : $user->id,
            'analysis_id' => $urlScanResponse['data']['id'],
            'url' => $url,
            'type'=>'url',
            'uploaded_at' => Carbon::now()->format('Y-m-d'),
        ]);

        $fraudCount->increment('url_scan_count', 1);

        CheckUrlResultJob::dispatch($scanUrl);

        $analysisUrl = Http::withHeaders([
            'x-apikey' => config('services.fraud_detection.api_key'),
        ])->get($urlScanResponse['data']['links']['self']);

        // $analysisUrlData=[

        // ]

        return $this->success([], 'Url is scanned in processing', 202);
    }

    // private function processFileScan($file,$fraudCount){


    // }


    public function getScannedFiles(){

        $user = auth()->user();

        $scannedFiles=Fraud::where('user_id',$user->enterpriseUser ? $user->enterpriseUser->id : $user->id)->where('type','file')->get();

        if($scannedFiles->isEmpty()){
            return $this->error([],'No scanned files found.',422);
        }

        return $this->success($scannedFiles,'scanned files',200);
    }
    public function getScannedUrls(){

        $user = auth()->user();

        $scannedFiles=Fraud::where('user_id',$user->enterpriseUser ? $user->enterpriseUser->id : $user->id)->where('type','url')->get();

        if($scannedFiles->isEmpty()){
            return $this->error([],'No scanned files found.',422);
        }

        return $this->success($scannedFiles,'scanned files',200);
    }


    public function deleteScanned($id){

        $user = auth()->user();

        $scannedFile=Fraud::where('user_id',$user->enterpriseUser ? $user->enterpriseUser->id : $user->id)->where('id',$id)->find($id);

        if(!$scannedFile){
            return $this->error([],'Scanned file not found.',422);
        }

        if ($scannedFile->file_url) {
                $previousImagePath = public_path($scannedFile->file_url);
                if (file_exists($previousImagePath)) {
                    unlink($previousImagePath);
                }
        }

        $scannedFile->delete();

        return $this->success([],'Scanned file deleted successfully.',200);
    }

}
