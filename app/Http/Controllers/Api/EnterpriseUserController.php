<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class EnterpriseUserController extends Controller
{
    use ApiResponse;
    public function userCreate(Request $request){
        $validator=Validator::make($request->all(),[
            'name'=>'required|string',
            'email'=>'required|email|unique:users,email',
            'role'=>'required|in:viewer,analyst',
            'password'=>'required|min:8',
        ]);

        if($validator->fails()){
            return $this->error([],$validator->errors()->first(),422);
        }

        $user=auth()->user();

        $user =User::create([
            'user_id'=>$user->id,
            'name'=>$request->name,
            'email'=>$request->email,
            'role'=>$request->role,
            'password'=>Hash::make($request->password),
        ]);

        return $this->success($user,'user created successfully.',200);
    }



    public function userList(){
        $users=User::where('user_id',auth()->user()->id)->get();

        if($users->isEmpty()){
            return $this->error([],'You did added any users.',422);
        }

        return $this->success($users,'users',200);
    }
    public function userDelete($id){
        $users=User::findOrFail($id)->delete();
        return $this->success([],'user deleted',200);
    }
}
