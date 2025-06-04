<?php

namespace App\Http\Controllers\Api\Scan;

use Carbon\Carbon;
use App\Models\Fraud;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use App\Jobs\CheckUrlResultJob;
use App\Http\Controllers\Controller;
use App\Jobs\CheckFileScanResultJob;
use Illuminate\Support\Facades\Http;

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
        $request->validate([
            'url' => 'required|url',
        ]);
        // dd(auth()->user()->id);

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

            CheckUrlResultJob::dispatch($scanUrl);

        // sleep(27);
        $analysisUrl = Http::withHeaders([
            'x-apikey' => config('services.fraud_detection.api_key'),
        ])->get($urlScanResponse['data']['links']['self']);


        // $attributes= $analysisUrl['data']['attributes'];
        // $status = $attributes['status'];
        // if ($status !== 'completed') {
        //     return $this->error('The URL scan is still in progress. Please check back later.', 202);
        // }

        // $malicious = $attributes['stats']['malicious'] ?? 0;
        // $suspicious = $attributes['stats']['suspicious'] ?? 0;
        // $riskScore = $malicious + $suspicious;

        // $fraud=Fraud::create([
        //     'user_id' => auth()->user()->id,
        //     'analysis_id' => $urlScanResponse['data']['id'],
        //     'url' => $request->input('url'),
        //     'type' => 'url',
        //     'uploaded_at' => Carbon::now()->format('Y-m-d'),
        //     'status' => $riskScore > 0 ? 'fraud' : 'safe',
        //     'risk_score' => $riskScore,
        // ]);


        return $this->success($analysisUrl, 'Url is scanned in processing', 202);
    }
}
