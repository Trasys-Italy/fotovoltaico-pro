<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Lead\Repositories\LeadRepository;

final class LeadIntakeController
{
    public function __invoke(Request $request, OrganizationRepository $organizations, LeadRepository $leads): JsonResponse
    {
        $config = config('trasys-intake');
        if (!is_array($config) || !is_string($config['token'] ?? null) || strlen($config['token']) < 32) {
            return response()->json(['error' => 'intake_unavailable'], 503);
        }
        foreach (['owner', 'source', 'type', 'pipeline', 'stage'] as $setting) {
            if (filter_var($config[$setting] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                return response()->json(['error' => 'intake_unavailable'], 503);
            }
        }
        if (!$request->isSecure()) return response()->json(['error' => 'https_required'], 400);
        if (!hash_equals($config['token'], $request->bearerToken() ?? '')) {
            return response()->json(['error' => 'unauthorized'], 401);
        }
        if (!$request->isJson()) return response()->json(['error' => 'expected_json'], 415);
        $body = $request->getContent();
        if (strlen($body) > 16384) return response()->json(['error' => 'payload_too_large'], 413);
        try {
            $input = json_decode($body, true, 12, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return response()->json(['error' => 'invalid_json'], 400);
        }
        if (!is_array($input)) return response()->json(['error' => 'invalid_payload'], 422);
        $validation = Validator::make($input, [
            'schema_version' => 'required|in:1.0',
            'external_id' => 'required|uuid',
            'source' => 'required|in:fotovoltaicopro.it',
            'source_page' => 'required|in:homepage,topbar,fcc,direct',
            'created_at' => 'required|date',
            'company' => 'required|array:name,vat_number,sector,municipality,province',
            'company.name' => 'required|string|max:140',
            'company.vat_number' => 'nullable|string|max:24',
            'company.sector' => 'nullable|string|max:24',
            'company.municipality' => 'required|string|max:100',
            'company.province' => 'required|regex:/^[A-Z]{2}$/D',
            'contact' => 'required|array:full_name,role,phone,email,preferred_contact_time',
            'contact.full_name' => 'required|string|max:120',
            'contact.role' => 'nullable|string|max:100',
            'contact.phone' => 'required|string|max:40',
            'contact.email' => 'required|email:rfc|max:254',
            'contact.preferred_contact_time' => 'nullable|string|max:24',
            'energy' => 'required|array:monthly_bill_range,roof_availability',
            'energy.monthly_bill_range' => 'nullable|string|max:24',
            'energy.roof_availability' => 'nullable|string|max:24',
            'notes' => 'nullable|string|max:1000',
            'privacy' => 'required|array:notice_version,acknowledged_at',
            'privacy.notice_version' => 'required|string|max:30',
            'privacy.acknowledged_at' => 'required|date',
            'campaign' => 'sometimes|array:code,channel,medium',
            'campaign.code' => 'required_with:campaign|regex:/^[a-z0-9-]{1,32}$/D',
            'campaign.channel' => 'required_with:campaign|in:linkedin,facebook,instagram',
            'campaign.medium' => 'required_with:campaign|in:organic,paid',
        ]);
        if ($validation->fails()) return response()->json(['error' => 'invalid_payload'], 422);
        $data = $validation->validated();
        $id = strtolower($data['external_id']);
        if (!hash_equals($id, strtolower($request->header('Idempotency-Key', '')))) {
            return response()->json(['error' => 'idempotency_key_mismatch'], 422);
        }
        $checksum = hash('sha256', $body);
        $company = $data['company'];
        $contact = $data['contact'];
        try {
            $leadId = DB::transaction(static function () use ($id, $checksum, $data, $config, $company, $contact, $organizations, $leads): int {
                DB::table('trasys_funnel_intake')->insert([
                    'external_id' => $id,
                    'checksum' => $checksum,
                    'campaign_code' => $data['campaign']['code'] ?? null,
                    'payload' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR)),
                    'source_created_at' => (new \DateTimeImmutable($data['created_at']))
                        ->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                    'received_at' => now('UTC'),
                ]);
                $organization = $organizations->create([
                    'entity_type' => 'organizations',
                    'name' => $company['name'],
                    'user_id' => $config['owner'],
                ]);
                $lead = $leads->create([
                    'entity_type' => 'leads',
                    'title' => 'Fotovoltaico Pro – ' . $company['name'],
                    'description' => $company['municipality'] . ' (' . $company['province'] . ')'
                        . "\n" . ($data['notes'] ?? ''),
                    'user_id' => $config['owner'],
                    'lead_source_id' => $config['source'],
                    'lead_type_id' => $config['type'],
                    'lead_pipeline_id' => $config['pipeline'],
                    'lead_pipeline_stage_id' => $config['stage'],
                    'person' => [
                        'name' => $contact['full_name'],
                        'organization_id' => $organization->id,
                        'emails' => [['label' => 'work', 'value' => $contact['email']]],
                        'contact_numbers' => [['label' => 'work', 'value' => $contact['phone']]],
                    ],
                ]);
                DB::table('trasys_funnel_intake')->where('external_id', $id)->update(['lead_id' => $lead->id]);
                return (int) $lead->id;
            }, 3);
            return response()->json(['lead_id' => $leadId], 201);
        } catch (UniqueConstraintViolationException $error) {
            $prior = DB::table('trasys_funnel_intake')->where('external_id', $id)->first();
            if ($prior === null) throw $error;
            if (!hash_equals($prior->checksum, $checksum)) {
                return response()->json(['error' => 'idempotency_conflict'], 409);
            }
            return response()->json(['lead_id' => $prior->lead_id]);
        }
    }
}
