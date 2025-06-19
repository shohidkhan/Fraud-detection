<?php

namespace App\Http\Controllers\Api\Contact;

use App\Models\User;
use App\Models\Contact;
use App\Mail\ContactMail;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

class ContactController extends Controller
{
    use ApiResponse;

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'message' => 'nullable|string|max:5000',
            'company_website' => 'nullable|string',
            'company_name' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors(), "Validation Error", 422);
        }

        $contact=Contact::create([
            'name' => $request->name,
            'email' => $request->email,
            'company_name' => $request->company_name,
            'company_website' => $request->company_website,
            'message' => $request->message,
        ]);


        $admin=User::where('role', 'admin')->first();

        Mail::to('support@xeltrasoftware.com')->send(new ContactMail($contact));

        return $this->success([], "Contact message sent successfully", 200);
    }
}
