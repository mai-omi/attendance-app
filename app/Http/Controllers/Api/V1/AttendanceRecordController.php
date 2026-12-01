<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexAttendanceRecordRequest;
use App\Http\Resources\AttendanceRecordDetailResource;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AttendanceRecordController extends Controller
{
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

    public function show(AttendanceRecord $attendanceRecord): AttendanceRecordDetailResource
    {
        $attendanceRecord->load(['user', 'attendanceBreaks', 'applications']);

        return new AttendanceRecordDetailResource($attendanceRecord);
    }
}
