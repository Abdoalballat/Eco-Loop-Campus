<?php

namespace App\Http\Controllers;

use App\Models\login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\Activity;
use Illuminate\Contracts\Support\ValidatedData;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Numeric;
use Ramsey\Uuid\Type\Integer;

class LoginController extends Controller
{

    public function employee(Request $request)
    {
        $query = login::where('role', ['employee','admin'])->latest();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $employees = $query->paginate(15);

        return view('admin-pages.employee-index', compact('employees'));
    }

    public function create()
    {
        return view('admin-pages.create-employee');
    }

    public function store(Request $request)
    {
        $validated_data = $request->validate([
            'name'  => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:login,email',
            'role'  => 'required|string|in:admin,employee,staff,student',
            'zone'  => 'nullable|string|max:100',
        ]);

        $final_data = [
            'name'     => $validated_data['name'],
            'email'    => $validated_data['email'],
            'role'     => $validated_data['role'],
            'zone'     => $validated_data['zone'] ?? null,
            'password' => Hash::make(Str::random(16)),
        ];


        $user = login::create($final_data);

        return redirect()->route('employee_index')->with('success', 'User has been added');
    }

    public function show(login $login)
    {
        $studentLogs = Activity::causedBy($login)->latest()->paginate(15);
        return view('admin-pages.users', compact('login', 'studentLogs'));
    }

    public function destroy(login $login)
    {   
        if (in_array($login->role, ['employee', 'staff'])) {
            $login->delete();
            return redirect()->route('employee_index')->with('success', 'User deleted');
        }

        return redirect()->route('employee_index')->with('error', 'Unauthorized deletion attempt');
    }

    // --------------------------------------------------- Login / Register ---------------------------------------------

    public function registerform()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $credentials = $request->validate([
            'university_id' => 'required|numeric|digits_between:1,10',
            'name'          => 'required|string|max:255',
            'email'         => 'required|unique:login,email|string|email|max:255',
            'password'      => 'required|string|confirmed|min:8',
            'college'       => 'nullable|string|max:255',
        ]);

        login::create([
            'university_id' => $credentials['university_id'],
            'name'          => $credentials['name'],
            'email'         => $credentials['email'],
            'password'      => Hash::make($credentials['password']),
            'college'       => $credentials['college'] ?? null,
            'role'          => 'student',
        ]);

        return redirect()->route('login')->with('success', 'Registration completed successfully');
    }

    public function loginform()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => 'required|string|email',
            'password' => 'required|string',
        ]);

        if (!Auth::attempt($credentials)) {
            return back()->withErrors(['email' => 'Wrong email or password.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $user = Auth::user();

        if ($user->role === 'admin') {
            return redirect()->route('dashboard')->with('success', 'Welcome ' . $user->name);
        }

        if (in_array($user->role, ['employee', 'staff'])) {
            return redirect()->route('employee.operations')->with('success', 'Welcome ' . $user->name);
        }

        if ($user->role === 'student') {
            return redirect()->route('student.dashboard', ['id' => $user->id])->with('success', 'Welcome ' . $user->name);
        }

        return redirect()->route('login')->with('error', 'Role not recognized');
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

}
