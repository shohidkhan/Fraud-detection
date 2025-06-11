<?php

namespace App\Http\Controllers\Api\Scan;

use Carbon\Carbon;
use App\Models\Fraud;
use App\Models\FraudCount;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use App\Jobs\CheckUrlResultJob;
use App\Http\Controllers\Controller;
use App\Jobs\CheckFileScanResultJob;
use Illuminate\Support\Facades\Http;
use Laravel\Cashier\Subscription;

class FraudDetectionController extends Controller
{
    use ApiResponse;


    public function index()
    {
        $scans = Fraud::where('user_id', auth()->user()->id)->get();
        return $this->success($scans, 'All scans retrieved successfully.', 200);
    }


    public function scanFile(Request $request)
    {


        $request->validate([
            'file' => 'required|file|mimes:jpg,jpeg,png,pdf,doc,docx|max:2048',
        ]);

        // scan the file for fraud detection
         $fileScanResponse=Http::withHeaders([
            'x-apikey' => config('services.fraud_detection.api_key'),
         ])
         ->attach('file',$request->file('file'), $request->file('file')->getClientOriginalName())
         ->post(config('services.fraud_detection.base_url') . 'files');


            $fileName = null;
         if ($request->hasFile('file')) {
                $file     = $request->file('file');
                $fileName = uploadImage($file, 'files');
            }


            $scanFile=Fraud::create([
                'user_id'=>auth()->user()->id,
                'analysis_id' => $fileScanResponse['data']['id'],
                'file_url' => $fileName ?? null,
                'uploaded_at' => Carbon::now()->format('Y-m-d'),
            ]);
            $FraudCount=FraudCount::where('user_id',auth()->user()->id)->first();
            $FraudCount->increment('file_scan_count',1);
            CheckFileScanResultJob::dispatch($scanFile);




        // sleep(25);
        // $res=Http::withHeaders([
        //     'x-apikey' => config('services.fraud_detection.api_key'),
        //     ])->get($fileScanResponse['data']['links']['self']);


        // //  return $fileScanResponse['data']['links']['self'];
        //  return $res->json();

        return $this->success([], 'File is being scanned for fraud detection. Please check back later.', 202);
    }


    public function scanUrl(Request $request)
    {
    //    return $request->user()->onTrial() ? 'yes' : 'no';
    //     $request->validate([
    //         'url' => 'required|url',
    //     ]);
        // dd(auth()->user()->id);

        $currentSubscription=$request->user()->subscriptions()->latest()->first();;
        // $plan=

        // if($)

        // scan the domain for fraud detection
        $urlScanResponse = Http::withHeaders([
            'x-apikey' => config('services.fraud_detection.api_key'),
        ])->asForm()->post(config('services.fraud_detection.base_url') . 'urls', [
            'url' => $request->input('url'),
        ]);
        // return $urlScanResponse->json();

         $scanUrl=Fraud::create([
                'user_id'=>auth()->user()->id,
                'analysis_id' => $urlScanResponse['data']['id'],
                'url' => $request->input('url') ?? null,
                'uploaded_at' => Carbon::now()->format('Y-m-d'),
            ]);
        $FraudCount=FraudCount::where('user_id',auth()->user()->id)->first();
        $FraudCount->increment('url_scan_count',1);

        CheckUrlResultJob::dispatch($scanUrl);

        // sleep(27);
        $analysisUrl = Http::withHeaders([
            'x-apikey' => config('services.fraud_detection.api_key'),
        ])->get($urlScanResponse['data']['links']['self']);


        return $this->success($analysisUrl, 'Url is scanned in processing', 202);
    }
}
