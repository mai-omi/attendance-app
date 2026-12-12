<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexAttendanceRecordRequest;
use App\Http\Requests\Api\V1\StoreAttendanceRecordRequest;
use App\Http\Requests\Api\V1\UpdateAttendanceRecordRequest;
use App\Http\Resources\AttendanceRecordDetailResource;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AttendanceRecordController extends Controller
{
    /**
     * Lists attendance records (AP01), optionally filtered by user_id,
     * date or month, paginated via `per_page`/`page` (defaults to 20).
     * Unauthenticated access is allowed.
     *
     * @param  IndexAttendanceRecordRequest  $request  validated query filters.
     * @return AnonymousResourceCollection paginated AttendanceRecordResource collection.
     */
    public function index(IndexAttendanceRecordRequest $request): AnonymousResourceCollection
    {
        $perPage = $request->integer('per_page') ?: 20;

        $attendanceRecords = AttendanceRecord::with(['user', 'attendanceBreaks'])
            ->when(
                $request->filled('user_id'),
                fn ($query) => $query->where('user_id', $request->integer('user_id'))
            )
            ->when(
                $request->filled('date'),
                fn ($query) => $query->whereDate('date', $request->string('date'))
            )
            ->when($request->filled('month'), function ($query) use ($request) {
                $month = Carbon::parse($request->string('month').'-01');

                $query->whereYear('date', $month->year)->whereMonth('date', $month->month);
            })
            ->latest('date')
            ->latest('id')
            ->paginate($perPage);

        return AttendanceRecordResource::collection($attendanceRecords);
    }

    /**
     * Shows a single attendance record with its user, breaks and correction
     * requests (AP02). Unauthenticated access is allowed; a missing ID is
     * converted to the API's 404 error shape by the exception handler.
     *
     * @param  AttendanceRecord  $attendanceRecord  resolved via route-model binding.
     * @return AttendanceRecordDetailResource the record with breaks/applications loaded.
     */
    public function show(AttendanceRecord $attendanceRecord): AttendanceRecordDetailResource
    {
        $attendanceRecord->load(['user', 'attendanceBreaks', 'applications']);

        return new AttendanceRecordDetailResource($attendanceRecord);
    }

    /**
     * Creates an attendance record for the authenticated user (AP03).
     * Requires `auth:sanctum`.
     *
     * @param  StoreAttendanceRecordRequest  $request  validated attendance fields.
     * @return JsonResponse the created record (201 Created).
     */
    public function store(StoreAttendanceRecordRequest $request): JsonResponse
    {
        $attendanceRecord = $request->user()->attendanceRecords()->create($request->validated());
        $attendanceRecord->load('user');

        return (new AttendanceRecordResource($attendanceRecord))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Updates an attendance record (AP04). Requires `auth:sanctum`; allowed
     * only for the owning user or an admin, per AttendanceRecordPolicy.
     *
     * @param  UpdateAttendanceRecordRequest  $request  validated fields to update.
     * @param  AttendanceRecord  $attendanceRecord  resolved via route-model binding.
     * @return AttendanceRecordResource the updated record.
     *
     * @throws AuthorizationException when the caller may not update it.
     */
    public function update(UpdateAttendanceRecordRequest $request, AttendanceRecord $attendanceRecord): AttendanceRecordResource
    {
        $this->authorize('update', $attendanceRecord);

        $attendanceRecord->update($request->validated());
        $attendanceRecord->load('user');

        return new AttendanceRecordResource($attendanceRecord);
    }

    /**
     * Deletes an attendance record (AP05). Requires `auth:sanctum`; allowed
     * only for the owning user or an admin, per AttendanceRecordPolicy.
     *
     * @param  AttendanceRecord  $attendanceRecord  resolved via route-model binding.
     * @return Response an empty 204 No Content response.
     *
     * @throws AuthorizationException when the caller may not delete it.
     */
    public function destroy(AttendanceRecord $attendanceRecord): Response
    {
        $this->authorize('delete', $attendanceRecord);

        $attendanceRecord->delete();

        return response()->noContent();
    }
}
