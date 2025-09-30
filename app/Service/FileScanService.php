<?php


namespace App\Service;

use App\Models\Fraud;
use App\Traits\ApiResponse;
use Spatie\Browsershot\Browsershot;
use Smalot\PdfParser\Parser;


class FileScanService{
    use ApiResponse;


   public function __construct(){

   }

   public function processFileScan($file,$fraudCount,$scannedContent){
          $filePath = $file;
                        $orgFileName = time() . '.' . $filePath->getClientOriginalExtension();
                        $path = $file->storeAs('public/uploads', $orgFileName);


                        $pdfParser = new Parser();
                        $pdf = $pdfParser->parseFile($file->getPathname());
                        $text = $pdf->getText();

                        ini_set('max_execution_time', 120); // 2 minutes
                        set_time_limit(300);

                        // Fraud words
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
                            - You will be provided pdf file.

                            Fraud words to detect:
                            Frauds words: $jsonFraudWords

                            Your task:
                            - You have to analyze the pdf file and identify if it contains any fraud words that  has given to you then keep each word in a <small style="color:red">here will be fraud word</small> tag.
                            - You have to provide me full html structure with DOCTYPE and css style from the given file to you the  with the fraud words highlighted and and all text will be same position as it was in the original file  after scanned.
                            - Provide a Risk percentage of the pdf file.
                            so total response should be: {
                                "html_structure": "html_structure",
                                risk_percentage: "risk_percentage",
                            }
                            EOT;

                        $userPrompt = <<<EOT
                            pdf file text :  $text
                        EOT;

        $content =  $scannedContent->fraudScan($userPrompt,$systemPrompt);
        $data = json_decode($content, true);

        $html = $data['html_structure'];
                            // return $html;
        $fileName = 'fraud_report_' . time() . '.pdf';
                            // Decode HTML entities if needed
        $html = html_entity_decode($html);

                            // Remove literal backslash-n and backslash-t characters
        $html = str_replace(['\\n', '\\t', '\\r'], '', $html);

                            // Optional: remove multiple spaces
        $html = preg_replace('/\s+/', ' ', $html);
        $html = str_replace('\\"', '"', $html);
        $fullHtml = <<<HTML
                    <!DOCTYPE html>
                    <html lang="en">
                    <head>
                    <meta charset="UTF-8">
                    <title>Fraud Report</title>
                    <style>
                    body { font-family: Arial, sans-serif; font-size: 12px; line-height: 1.4; }
                    small { color: red; font-weight: bold; }
                    </style>
                    </head>
                    <body>
                    $html
                    </body>
                    </html>
            HTML;

        if (config('services.app_env') == 'local') {
            Browsershot::html($fullHtml)
                ->format('A4')
                ->showBackground() // 👈 add this line
                ->save(storage_path('app/public/fraud/' . $fileName));
        } else {
            Browsershot::html(view('fraud', compact('html'))->render())
                ->setNodeBinary(config('services.node'))
                ->setNpmBinary(config('services.npm'))
                ->showBackground() // 👈 add this line
                ->format('A4')
                ->save(storage_path('app/public/fraud/' . $fileName));
        }
        $fraudCount->increment('file_scan_count', 1);
         $user = auth()->user();
         $scanUrl = Fraud::create([
            'user_id' => $user->enterpriseUser ? $user->enterpriseUser->id : $user->id,
            'original_file' => "storage/uploads/" . $orgFileName,
            'file_url' => "storage/fraud/".$fileName,
            'type'=>'file',
            'risk_score' => $data['risk_percentage'],
        ]);
        return $this->success([], 'file scanned successfully', 202);
   }
}
