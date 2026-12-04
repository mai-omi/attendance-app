<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAttendanceRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Partial update (FN061): a field is validated/updated only when the
     * caller actually sends it ("sometimes"); an omitted field keeps the
     * record's existing value instead of 422ing or being wiped to null.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'date' => [
                'sometimes',
                'required',
                'date_format:Y-m-d',
                // Scoped by the record's own owner, not the caller — an admin
                // editing someone else's record must be checked against that
                // owner's other dates, not the admin's own.
                Rule::unique('attendance_records', 'date')
                    ->where('user_id', $this->route('attendanceRecord')->user_id)
                    ->ignore($this->route('attendanceRecord')),
            ],
            'clock_in' => ['sometimes', 'required', 'date_format:H:i:s'],
            'clock_out' => ['nullable', 'date_format:H:i:s', 'after:clock_in'],
            'comment' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.required' => '勤怠日は必須です。',
            'date.date_format' => '勤怠日はYYYY-MM-DD形式で指定してください。',
            'date.unique' => 'この日付の勤怠は既に登録されています。',
            'clock_in.required' => '出勤時刻は必須です。',
            'clock_in.date_format' => '出勤時刻はHH:MM:SS形式で指定してください。',
            'clock_out.date_format' => '退勤時刻はHH:MM:SS形式で指定してください。',
            'clock_out.after' => '退勤時刻は出勤時刻より後の時刻を指定してください。',
            'comment.max' => '備考は255文字以内で入力してください。',
        ];
    }
}
