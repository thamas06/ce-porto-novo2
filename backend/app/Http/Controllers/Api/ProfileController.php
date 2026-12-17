<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\PushToken;
use App\Models\User;
use App\Services\MediaService;
use App\Services\Notifier;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public static function present(User $user): array
    {
        return [
            'user' => $user->only('id', 'name', 'email', 'phone', 'role', 'status', 'deletion_requested_at') + [
                'role_label' => $user->isActive() ? User::ROLES[$user->role] : 'Invité',
                'is_admin' => $user->isAdmin(), 'is_leader' => $user->isLeader(), 'is_super' => $user->isSuper(),
                'led_departments' => $user->isLeader() ? $user->ledDepartmentIds() : [],
                'notifications' => collect(User::NOTIFICATIONS)->map(fn ($label, $key) => ['label' => $label, 'enabled' => $user->wants($key)]),
            ],
            'member' => $user->member ? MemberController::full($user->member) : null,
            'hideable' => Member::HIDEABLE,
        ];
    }

    public function show(Request $request)
    {
        return response()->json(self::present($request->user()->load('member.departments')));
    }

    public function update(Request $request)
    {
        $member = $request->user()->member ?? new Member(['user_id' => $request->user()->id]);
        $data = $request->validate(MemberController::rules());
        $data['phone'] = Phone::normalize($data['phone']) ?? throw ValidationException::withMessages(['phone' => 'Numéro invalide. Exemple : 01 97 00 00 00.']);
        $data += $request->validate(['hidden_fields' => 'sometimes|array', 'hidden_fields.*' => Rule::in(array_keys(Member::HIDEABLE)), 'birthday_message' => 'sometimes|boolean']);

        $member->fill($data)->save();
        $request->user()->update(['name' => $member->fullName()]);

        return $this->show($request);
    }

    public function photo(Request $request, MediaService $media)
    {
        $request->validate(['photo' => 'required|file|max:10240']);
        $member = $request->user()->member ?? abort(422, 'Complétez d\'abord votre fiche.');
        $old = $member->photo;
        $member->update(['photo' => $media->image($request->file('photo'), 'photos', 600)]);
        $media->delete($old);

        return $this->show($request);
    }

    public function password(Request $request)
    {
        $data = $request->validate(['current_password' => 'required|string', 'password' => 'required|string|min:6|max:200|confirmed']);
        if (! Hash::check($data['current_password'], (string) $request->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'Mot de passe actuel incorrect.']);
        }
        $request->user()->update(['password' => $data['password']]);
        $request->user()->tokens()->whereKeyNot($request->attributes->get('access_token')->id)->delete();

        return response()->noContent();
    }

    public function preferences(Request $request)
    {
        $data = $request->validate(['notifications' => 'required|array', 'notifications.*' => 'boolean']);
        $user = $request->user();
        $user->forceFill(['notification_prefs' => array_merge($user->notification_prefs ?? [], array_intersect_key($data['notifications'], User::NOTIFICATIONS))])->save();

        return $this->show($request);
    }

    public function pushToken(Request $request)
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:200', 'regex:/^Expo(nent)?PushToken\[.+\]$/'], 'platform' => 'nullable|string|max:10']);
        // Un téléphone prêté change de compte : le jeton suit le dernier connecté.
        PushToken::updateOrCreate(['token' => $data['token']], ['user_id' => $request->user()->id, 'platform' => $data['platform'] ?? null]);

        return response()->noContent();
    }

    /** Droit à l'effacement : la demande est traitée par un administrateur. */
    public function requestDeletion(Request $request, Notifier $notifier)
    {
        $user = $request->user();
        $cancel = $request->boolean('cancel');
        $user->forceFill(['deletion_requested_at' => $cancel ? null : now()])->save();
        if (! $cancel) {
            $notifier->send(User::query()->active()->whereIn('role', ['super_admin', 'admin']), 'announcement', 'Demande de suppression de données', $user->name, 'admin:users');
        }

        return $this->show($request);
    }
}
