<?php

namespace App\Http\Controllers;

use App\Models\ModuleRecord;
use App\Services\Modules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The optional modules: switches, records of every type, files and summaries. */
class ModuleController extends Controller
{
    public function catalog(Request $request)
    {
        return Modules::catalog($request->user()->organisation, $request->user());
    }

    public function toggle(Request $request, string $module)
    {
        abort_unless(Modules::module($module), 404);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $org = $request->user()->organisation;
        $list = array_values(array_diff($org->modules ?? [], [$module]));
        if ($data['enabled']) {
            $list[] = $module;
        }
        $org->modules = $list;
        $org->save();

        return Modules::catalog($org, $request->user());
    }

    public function index(Request $request, string $module, string $type)
    {
        $t = $this->typeOrFail($request, $module, $type);
        $q = ModuleRecord::where('module', $module)->where('type', $type)
            ->when($request->integer('project_id'), fn ($x, $id) => $x->where('project_id', $id))
            ->when($request->query('status'), fn ($x, $s) => $x->where('status', $s))
            ->when($request->query('q'), fn ($x, $s) => $x->where('title', 'like', '%'.addcslashes($s, '%_').'%'))
            ->orderByDesc('record_date')->orderByDesc('id');
        $records = $q->limit(500)->get();

        return ['records' => Modules::present($records, $t)];
    }

    /** id → title of a record type, for pick lists (e.g. workers on the attendance form). */
    public function options(Request $request, string $module, string $type)
    {
        $this->typeOrFail($request, $module, $type);

        return ModuleRecord::where('module', $module)->where('type', $type)->orderBy('title')
            ->get(['id', 'title'])->map(fn ($r) => ['id' => $r->id, 'title' => $r->title]);
    }

    public function store(Request $request, string $module, string $type)
    {
        $t = $this->typeOrFail($request, $module, $type);
        $this->ensure(in_array($request->user()->role, $t['write'], true), 'Your role cannot add '.strtolower($t['plural']).'.');
        $record = new ModuleRecord(['module' => $module, 'type' => $type, 'created_by' => $request->user()->id, 'data' => []]);
        $record->status = $t['statuses'][0] ?? null;
        $this->fill($request, $record, $t, true);

        return response()->json(Modules::present(collect([$record->fresh()]), $t)[0], 201);
    }

    public function update(Request $request, string $module, string $type, ModuleRecord $record)
    {
        $t = $this->typeOrFail($request, $module, $type);
        abort_unless($record->module === $module && $record->type === $type, 404);
        $this->ensure(in_array($request->user()->role, $t['write'], true), 'Your role cannot change '.strtolower($t['plural']).'.');
        $this->fill($request, $record, $t, false);

        return Modules::present(collect([$record->fresh()]), $t)[0];
    }

    public function setStatus(Request $request, ModuleRecord $record)
    {
        $t = $this->typeOrFail($request, $record->module, $record->type);
        $data = $request->validate(['status' => ['required', Rule::in($t['statuses'])]]);
        $this->ensure(in_array($request->user()->role, $t['approve'], true), 'Your role cannot change the status.');
        $record->update(['status' => $data['status']]);

        return Modules::present(collect([$record]), $t)[0];
    }

    public function destroy(Request $request, ModuleRecord $record)
    {
        $t = $this->typeOrFail($request, $record->module, $record->type);
        $user = $request->user();
        $mine = $record->created_by === $user->id && in_array($user->role, $t['write'], true);
        $this->ensure($mine || in_array($user->role, ['owner', 'admin', 'project_manager'], true), 'Only the person who added it or a manager can delete this.');
        $inUse = ModuleRecord::where('module', $record->module)->get()->contains(function ($r) use ($record) {
            $rt = Modules::type($r->module, $r->type);
            foreach ($rt['fields'] as $f) {
                if ($f['type'] === 'ref' && $f['ref'] === $record->module.'.'.$record->type && (int) ($r->data[$f['key']] ?? 0) === $record->id) {
                    return true;
                }
            }

            return false;
        });
        if ($inUse) {
            throw ValidationException::withMessages(['record' => 'This is used by other entries, so it cannot be deleted.']);
        }
        foreach ($t['fields'] as $f) {
            if ($f['type'] === 'file' && is_array($record->data[$f['key']] ?? null)) {
                Storage::delete($record->data[$f['key']]['path']);
            }
        }
        $record->delete();

        return response()->noContent();
    }

    public function summary(Request $request, string $module)
    {
        $m = Modules::module($module);
        abort_unless($m, 404);
        $this->ensureEnabled($request, $module);

        return Modules::summary($module, $request->integer('project_id') ?: null);
    }

    public function fileLink(Request $request, ModuleRecord $record, string $field)
    {
        $this->typeOrFail($request, $record->module, $record->type);
        abort_unless(is_array($record->data[$field] ?? null), 404);

        return ['url' => URL::temporarySignedRoute('modules.file', now()->addHours(2), ['record' => $record->id, 'field' => $field])];
    }

    public function file(int $record, string $field)
    {
        $r = ModuleRecord::withoutGlobalScopes()->findOrFail($record);
        $f = $r->data[$field] ?? null;
        abort_unless(is_array($f) && Storage::exists($f['path']), 404);

        return Storage::response($f['path'], $f['name'] ?? null, ['Cache-Control' => 'private, max-age=7200']);
    }

    // ---- helpers ----

    private function typeOrFail(Request $request, string $module, string $type): array
    {
        $t = Modules::type($module, $type);
        abort_unless($t, 404);
        $this->ensureEnabled($request, $module);

        return $t;
    }

    private function ensureEnabled(Request $request, string $module): void
    {
        if (! $request->user()->organisation->hasModule($module)) {
            abort(response()->json(['message' => 'This module is switched off for your company. An owner or admin can switch it on in Modules.', 'code' => 'module_off'], 403));
        }
    }

    private function ensure(bool $ok, string $message): void
    {
        if (! $ok) {
            abort(response()->json(['message' => $message, 'code' => 'forbidden'], 403));
        }
    }

    private function fill(Request $request, ModuleRecord $record, array $t, bool $creating): void
    {
        $orgId = $request->user()->organisation_id;
        $rules = [];
        if ($t['project']) {
            $rules['project_id'] = [$creating ? 'required' : 'sometimes', 'integer', Rule::exists('projects', 'id')->where('organisation_id', $orgId)];
        }
        foreach ($t['fields'] as $f) {
            $req = ! empty($f['required']) && ($creating || $f['type'] !== 'file') ? 'required' : 'nullable';
            $rules[$f['key']] = match ($f['type']) {
                'number', 'money' => [$req, 'numeric', 'min:0', 'max:999999999999'],
                'percent' => [$req, 'numeric', 'min:0', 'max:100'],
                'date' => [$req, 'date'],
                'select' => [$req, Rule::in($f['options'])],
                'ref' => [$req, 'integer', Rule::exists('module_records', 'id')->where('organisation_id', $orgId)
                    ->where('module', explode('.', $f['ref'])[0])->where('type', explode('.', $f['ref'])[1])],
                'user' => [$req, 'integer', Rule::exists('users', 'id')->where('organisation_id', $orgId)],
                'file' => [$creating && ! empty($f['required']) ? 'required' : 'nullable', 'file', 'max:20480',
                    'mimes:jpg,jpeg,png,webp,heic,pdf,dwg,dxf,doc,docx,xls,xlsx,csv,txt,zip'],
                'textarea' => [$req, 'string', 'max:5000'],
                default => [$req, 'string', 'max:255'],
            };
        }
        $valid = $request->validate($rules);

        $data = $record->data ?? [];
        foreach ($t['fields'] as $f) {
            $k = $f['key'];
            if ($f['type'] === 'file') {
                if ($request->hasFile($k)) {
                    if (is_array($data[$k] ?? null)) {
                        Storage::delete($data[$k]['path']);
                    }
                    $file = $request->file($k);
                    $data[$k] = [
                        'path' => $file->store("orgs/$orgId/modules/{$record->module}"),
                        'name' => mb_substr($file->getClientOriginalName(), 0, 150),
                        'size' => $file->getSize(),
                    ];
                }

                continue;
            }
            if (! array_key_exists($k, $valid) && ! $creating) {
                continue;
            }
            $v = $valid[$k] ?? null;
            $data[$k] = match ($f['type']) {
                'number', 'money', 'percent' => $v === null ? null : round((float) $v, 3),
                'ref', 'user' => $v === null ? null : (int) $v,
                default => $v === null ? null : trim((string) $v),
            };
        }

        $record->fill(Modules::derive($t, $data) + [
            'project_id' => $t['project'] ? ($valid['project_id'] ?? $record->project_id) : null,
            'data' => $data,
        ]);
        $record->save();
    }
}
