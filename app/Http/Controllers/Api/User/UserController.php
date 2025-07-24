<?php

namespace App\Http\Controllers\Api\User;

use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;

class UserController extends Controller
{
    private $repo;

    public function __construct(UserRepository $repo)
    {
        $this->repo = $repo;
    }

    public function index()
    {
        return response()->json(['message' => $this->repo->index()], 200);
    }

    public function show($id)
    {
        return response()->json(['message' => $this->repo->show($id)], 200);
    }
    public function store(Request $request)
    {
        //variable to get the data without repeating the code
        $data = $request->all();

        //validation of the data
        $validator = Validator::make($data, [
            'email' => 'required|string|max:255|unique:users,email',
            'password' => 'required|string|min:8',
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',

        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        //to filter what the system will get only // what could be edited
        $input = Arr::only($data, ['email', 'first_name', 'middle_name', 'last_name', 'contact_no', 'address', 'barangay', 'municipality', 'province', 'birth_day', 'business_name', 'business_address', 'business_contact_no']);

        return response()->json(['message' => $this->repo->store($input)], 200);
    }

    public function update(Request $request, $id)
    {
        //variable to get the data without repeating the code
        $data = $request->all();

        //validation of the data
        $validator = Validator::make($data, [
            'email' => 'required|string|max:255|unique:users,email' . $id,
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        //to filter what the system will get only
        $input = Arr::only($data, ['email', 'first_name', 'middle_name', 'last_name', 'contact_no', 'address', 'barangay', 'municipality', 'province', 'birth_day', 'business_name', 'business_address', 'business_contact_no']);

        return response()->json(['message' => $this->repo->update($input, $id)], 200);
    }

    public function destroy($id)
    {
        return response()->json(['message' => $this->repo->delete($id)], 200);
    }
}
