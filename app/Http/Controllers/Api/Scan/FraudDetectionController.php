<?php

namespace App\Http\Controllers\Api\Scan;

use Carbon\Carbon;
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

class FraudDetectionController extends Controller
{
    use ApiResponse;


    public function index(){

        $user = auth()->user();
        $scans = Fraud::where('user_id', $user->enterpriseUser ? $user->enterpriseUser->id : $user->id)->get();

        // return $scans;

        if($scans->isEmpty()){
            return $this->error([],'Not Found Data',422);
        }
        return $this->success($scans, 'All scans retrieved successfully.', 200);
    }


    public function scanFile(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:jpg,jpeg,png,pdf,doc,docx|max:10248',
        ]);
        $user = $request->user();


        if($user->role ==  'admin'){
            $plan=Plan::where('slug','enterprise')->first();
            $fraudCount=FraudCount::create([
                'user_id'=>$user->id,
                'plan_id'=>$plan->id
            ]);

            return $this->processFileScan($request->file('file'),$fraudCount);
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

            return $this->processFileScan($request->file('file'), $fraudCount);
        }

        // Free & Other Plans: Check Limit

        // return
        if ($fraudCount->file_scan_count >= $product->metadata->file_scan_limit) {
            return $this->error([], 'You have reached the File scan limit. Upgrade your plan.', 422);
        }



        return $this->processFileScan($request->file('file'),$fraudCount);

    }


   public function scanUrl(Request $request){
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

    private function processFileScan($file,$fraudCount){
        // scan the file for fraud detection
        $fileScanResponse=Http::withHeaders([
            'x-apikey' => config('services.fraud_detection.api_key'),
         ])
         ->attach('file',$file, $file->getClientOriginalName())
         ->post(config('services.fraud_detection.base_url') . 'files');


        $fileName = null;
         if ($file) {
                $fileName = uploadImage($file, 'files');
            }
            $user = auth()->user();
            $scanFile=Fraud::create([
                'user_id'=>$user->enterpriseUser ? $user->enterpriseUser->id : $user->id,
                'analysis_id' => $fileScanResponse['data']['id'],
                'file_url' => $fileName ?? null,
                'uploaded_at' => Carbon::now()->format('Y-m-d'),
            ]);

            $fraudCount->increment('file_scan_count', 1);

            CheckFileScanResultJob::dispatch($scanFile);



        return $this->success([], 'File is being scanned for fraud detection. Please check it later.', 202);
    }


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
