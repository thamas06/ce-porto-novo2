<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Member;
use App\Models\User;
use App\Services\Export\TableExporter;
use App\Services\MediaService;
use App\Support\Audit;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MemberController extends Controller
{
    public static function rules(): array
    {
        return [
            'last_name' => 'required|string|max:80', 'first_names' => 'required|string|max:120',
            'birth_date' => 'required|date|before:today|after:1900-01-01', 'gender' => ['required', Rule::in(array_keys(Member::GENDERS))],
            'marital_status' => ['nullable', Rule::in(array_keys(Member::MARITAL))], 'profession' => 'required|string|max:120', 'bio' => 'nullable|string|max:300',
            'phone' => 'required|string|max:30', 'email' => 'nullable|email|max:190', 'address' => 'nullable|string|max:250',
            'joined_at' => 'nullable|date|before_or_equal:today', 'baptized_at' => 'nullable|date|before_or_equal:today',
        ];
    }

    /** Fiche complète : le membre lui-même et les administrateurs. */
    public static function full(Member $m): array
    {
        return $m->only('id', 'user_id', 'last_name', 'first_names', 'gender', 'marital_status', 'profession', 'bio', 'phone', 'email', 'address', 'status', 'birthday_message') + [
            'name' => $m->fullName(), 'age' => $m->birth_date?->age, 'photo' => MediaService::url($m->photo),
            'birth_date' => $m->birth_date?->toDateString(), 'joined_at' => $m->joined_at?->toDateString(), 'baptized_at' => $m->baptized_at?->toDateString(),
            'hidden_fields' => $m->hidden_fields ?? Member::HIDDEN_BY_DEFAULT,
            'departments' => $m->departments->map->only('id', 'name')->values(),
            'gender_label' => Member::GENDERS[$m->gender] ?? null, 'marital_label' => Member::MARITAL[$m->marital_status] ?? null, 'status_label' => Member::STATUSES[$m->status],
        ];
    }

    /** Ce qu'un autre membre a le droit de voir. */
    public static function present(Member $m, User $viewer): array
    {
        $data = array_replace(self::full($m), ['birth_date' => $m->birth_date?->toDateString()]);
        if ($viewer->isAdmin() || $m->user_id === $viewer->id) {
            return $data;
        }
        foreach (array_keys(Member::HIDEABLE) as $field) {
            if ($m->hides($field)) {
                $data[$field] = null;
            }
        }
        if ($data['birth_date'] === null) {
            $data['age'] = null;
        } else {
            // L'année de naissance reste privée ; l'âge et le jour suffisent.
            $data['birthday'] = $m->birth_date->format('m-d');
            unset($data['birth_date']);
        }
        if ($data['marital_status'] === null) {
            $data['marital_label'] = null;
        }
        unset($data['hidden_fields'], $data['birthday_message']);
        if (! $viewer->isLeader()) {
            unset($data['status'], $data['status_label']);
        }

        return $data;
    }

    private function visible(User $viewer)
    {
        $query = Member::query();
        // Une fiche saisie par le secrétariat sans compte n'a pas donné son accord : seuls les responsables la voient.
        if (! $viewer->isLeader()) {
            $query->where('status', '!=', 'transferred')->whereHas('user', fn ($q) => $q->active());
        } elseif (! $viewer->isAdmin()) {
            $query->where(fn ($q) => $q->whereNull('user_id')->orWhereHas('user', fn ($u) => $u->active()));
        } else {
            $query->where(fn ($q) => $q->whereNull('user_id')->orWhereHas('user', fn ($u) => $u->where('status', '!=', 'pending')));
        }

        return $query;
    }

    private function filtered(Request $request)
    {
        $viewer = $request->user();
        $request->validate(['age_min' => 'nullable|integer|min:0|max:120', 'age_max' => 'nullable|integer|min:0|max:120']);
        $query = $this->visible($viewer)->with('departments', 'user:id,status,role')->orderBy('last_name')->orderBy('first_names');
        $this->search($query, ['last_name', 'first_names'], $request->input('search'));

        // Chercher sur un champ masqué révélerait ce que le membre a choisi de cacher.
        $shown = fn (string $field) => fn ($q) => $viewer->isAdmin() ? $q : $q->where(function ($w) use ($field) {
            $w->whereNotNull('hidden_fields')->whereJsonDoesntContain('hidden_fields', $field);
            if (! in_array($field, Member::HIDDEN_BY_DEFAULT, true)) {
                $w->orWhereNull('hidden_fields');
            }
        });
        if ($request->filled('profession')) {
            $query->where($shown('profession'));
            $this->search($query, ['profession'], $request->input('profession'));
        }
        if ($request->filled('address')) {
            $query->where($shown('address'));
            $this->search($query, ['address'], $request->input('address'));
        }
        if ($request->filled('age_min') || $request->filled('age_max')) {
            $query->where($shown('birth_date'));
            if ($request->filled('age_min')) {
                $query->where('birth_date', '<=', now()->subYears($request->integer('age_min'))->toDateString());
            }
            if ($request->filled('age_max')) {
                $query->where('birth_date', '>', now()->subYears($request->integer('age_max') + 1)->toDateString());
            }
        }
        if ($request->filled('department_id')) {
            $query->whereHas('departments', fn ($q) => $q->where('departments.id', $request->integer('department_id')));
        }
        if ($request->filled('gender')) {
            $query->where('gender', $request->input('gender'));
        }
        if ($request->filled('status') && $viewer->isLeader()) {
            $query->where('members.status', $request->input('status'));
        }

        return $query;
    }

    public function index(Request $request)
    {
        return response()->json($this->filtered($request)->paginate($this->perPage($request))->through(fn ($m) => self::present($m, $request->user())
            + ($request->user()->isAdmin() ? ['has_account' => $m->user_id !== null, 'role' => $m->user?->role] : [])));
    }

    public function show(Request $request, int $id)
    {
        return response()->json(self::present($this->visible($request->user())->with('departments')->findOrFail($id), $request->user()));
    }

    public function options()
    {
        return response()->json([
            'statuses' => Member::STATUSES, 'genders' => Member::GENDERS, 'marital' => Member::MARITAL,
            'departments' => Department::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** @return array{0:array,1:?array} */
    private function validated(Request $request): array
    {
        $data = $request->validate(self::rules() + ['status' => ['required', Rule::in(array_keys(Member::STATUSES))]]);
        $departments = $request->validate(['department_ids' => 'sometimes|array', 'department_ids.*' => 'integer|exists:departments,id'])['department_ids'] ?? null;
        $data['phone'] = Phone::normalize($data['phone']) ?? throw ValidationException::withMessages(['phone' => 'Numéro invalide. Exemple : 01 97 00 00 00.']);

        return [$data, $departments];
    }

    public function store(Request $request)
    {
        [$data, $departments] = $this->validated($request);
        $member = DB::transaction(function () use ($data, $departments) {
            $member = Member::create($data);
            $member->departments()->sync($departments ?? []);

            return $member;
        });
        Audit::log('member.created', $member->fullName());

        return response()->json(self::full($member->refresh()->load('departments')), 201);
    }

    public function update(Request $request, Member $member)
    {
        [$data, $departments] = $this->validated($request);
        DB::transaction(function () use ($member, $data, $departments) {
            $member->fill($data);
            $changed = array_keys($member->getDirty());
            $member->save();
            if ($departments !== null) {
                $member->departments()->sync($departments);
            }
            $member->user?->update(['name' => $member->fullName()]);
            // Le journal garde quels champs ont changé, pas leur contenu personnel.
            Audit::log('member.updated', $member->fullName(), ['champs' => $changed]);
        });

        return response()->json(self::full($member->load('departments')));
    }

    public function photo(Request $request, Member $member, MediaService $media)
    {
        $request->validate(['photo' => 'required|file|max:10240']);
        $old = $member->photo;
        $member->update(['photo' => $media->image($request->file('photo'), 'photos', 600)]);
        $media->delete($old);

        return response()->json(self::full($member->load('departments')));
    }

    public function destroy(Request $request, Member $member, MediaService $media)
    {
        abort_if($member->user_id === $request->user()->id, 422, 'Vous ne pouvez pas supprimer votre propre fiche.');
        abort_if($member->user && $member->user->role !== 'member' && ! $request->user()->isSuper(), 403, 'Seul le super administrateur peut supprimer un responsable.');
        $name = $member->fullName();
        $photo = $member->photo;
        DB::transaction(function () use ($member) {
            $user = $member->user;
            $member->delete();
            $user?->delete();
        });
        $media->delete($photo);
        Audit::log('member.deleted', $name);

        return response()->noContent();
    }

    /** Anniversaires du jour ou d'un mois. */
    public function birthdays(Request $request)
    {
        $month = $request->validate(['month' => 'nullable|integer|min:1|max:12'])['month'] ?? now()->month;
        $viewer = $request->user();

        return response()->json($this->visible($viewer)->with('departments')->whereIn('status', ['active', 'away'])->whereMonth('birth_date', $month)->get()
            ->filter(fn ($m) => $viewer->isAdmin() || ! $m->hides('birth_date'))
            ->sortBy(fn ($m) => $m->birth_date->format('d'))->values()
            ->map(fn ($m) => self::birthday($m, $viewer)));
    }

    public static function birthday(Member $m, User $viewer): array
    {
        return ['id' => $m->id, 'name' => $m->fullName(), 'photo' => $m->hides('photo') && ! $viewer->isAdmin() ? null : MediaService::url($m->photo), 'day' => $m->birth_date->day, 'month' => $m->birth_date->month,
            'age' => now()->year - $m->birth_date->year, 'today' => $m->birth_date->format('m-d') === now()->format('m-d')];
    }

    public function export(Request $request, string $format, TableExporter $exporter)
    {
        $members = $this->filtered($request)->get();
        $date = fn ($d) => $d?->format('d/m/Y') ?? '';
        $departments = fn ($m) => $m->departments->pluck('name')->join(', ');
        Audit::log('members.exported', strtoupper($format), ['nombre' => $members->count()]);

        if ($format === 'pdf') {
            $columns = [['label' => 'Nom', 'width' => 1.8], ['label' => 'Âge', 'width' => .5], ['label' => 'Téléphone', 'width' => 1.3], ['label' => 'Profession', 'width' => 1.3], ['label' => 'Département', 'width' => 1.4], ['label' => 'Quartier', 'width' => 1.2], ['label' => 'Statut', 'width' => .9]];
            $content = $exporter->pdf('Liste des membres', $members->count().' membre(s)', $columns, $members->map(fn ($m) => [$m->last_name.' '.$m->first_names, (string) $m->birth_date?->age, $m->phone, $m->profession, $departments($m), $m->address, Member::STATUSES[$m->status]])->all());
            $mime = 'application/pdf';
        } else {
            $columns = array_map(fn ($l) => ['label' => $l, 'width' => 1.2], ['Nom', 'Prénoms', 'Sexe', 'Date de naissance', 'Âge', 'Situation', 'Profession', 'Téléphone', 'E-mail', 'Adresse', 'Départements', 'Adhésion', 'Baptême', 'Statut']);
            $content = $exporter->xlsx('Liste des membres au '.now()->format('d/m/Y'), $columns, $members->map(fn ($m) => [
                $m->last_name, $m->first_names, Member::GENDERS[$m->gender] ?? '', $date($m->birth_date), $m->birth_date?->age ?? '', Member::MARITAL[$m->marital_status] ?? '', $m->profession, $m->phone, $m->email, $m->address,
                $departments($m), $date($m->joined_at), $date($m->baptized_at), Member::STATUSES[$m->status],
            ])->all());
            $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        }

        return response($content, 200, ['Content-Type' => $mime, 'Content-Disposition' => 'attachment; filename="membres-'.now()->format('Y-m-d').".{$format}\""]);
    }

    // ─── Départements ───────────────────────────────────────────────────

    public function departments()
    {
        return response()->json(Department::with('leader')->withCount('members')->orderBy('name')->get()
            ->map(fn ($d) => $d->only('id', 'name', 'description', 'leader_id', 'members_count') + ['leader' => $d->leader?->fullName()]));
    }

    public function saveDepartment(Request $request, ?Department $department = null)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('departments')->ignore($department?->id)],
            'description' => 'nullable|string|max:250', 'leader_id' => 'nullable|integer|exists:members,id',
        ]);
        $department?->exists ? $department->update($data) : $department = Department::create($data);
        Audit::log('department.saved', $department->name);

        return $this->departments();
    }

    public function deleteDepartment(Department $department)
    {
        $department->delete();
        Audit::log('department.deleted', $department->name);

        return response()->noContent();
    }
}
