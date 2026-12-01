<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;

class StampCorrectionRequest extends FormRequest
{
    /**
     * @var array<int, array{break_in: ?string, break_out: ?string}>|null
     */
    private ?array $submittedBreaksCache = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'new_clock_in' => ['required', 'string'],
            'new_clock_out' => ['required', 'string'],
            'new_break_in' => ['array'],
            'new_break_in.*' => ['nullable', 'string'],
            'new_break_out' => ['array'],
            'new_break_out.*' => ['nullable', 'string'],
            'comment' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'new_clock_in.required' => '出勤時間を入力してください',
            'new_clock_out.required' => '退勤時間を入力してください',
            'comment.required' => '備考を記入してください',
        ];
    }

    public function withValidator(ValidatorContract $validator): void
    {
        $validator->after(function (ValidatorContract $validator) {
            $clockIn = $this->input('new_clock_in') ?: null;
            $clockOut = $this->input('new_clock_out') ?: null;

            if ($clockIn && $clockOut && $clockIn > $clockOut) {
                $validator->errors()->add('new_clock_out', '出勤時間もしくは退勤時間が不適切な値です');
            }

            foreach ($this->submittedBreaks() as $index => $break) {
                $breakIn = $break['break_in'];
                $breakOut = $break['break_out'];

                if (! $breakIn && $breakOut) {
                    $validator->errors()->add("new_break_in.$index", '休憩開始時間を入力してください');

                    continue;
                }

                if ($breakIn && (($clockIn && $breakIn < $clockIn) || ($clockOut && $breakIn > $clockOut))) {
                    $validator->errors()->add("new_break_in.$index", '休憩時間が不適切な値です');
                }

                if ($breakOut && $clockOut && $breakOut > $clockOut) {
                    $validator->errors()->add("new_break_out.$index", '休憩時間もしくは退勤時間が不適切な値です');
                }
            }
        });
    }

    /**
     * The submitted break rows, keyed by their original form index. Rows
     * where both break_in and break_out are empty (such as the blank row
     * appended for adding a new break) are skipped. Memoized since this is
     * read both during validation and, on success, by the controller.
     *
     * @return array<int, array{break_in: ?string, break_out: ?string}>
     */
    public function submittedBreaks(): array
    {
        if ($this->submittedBreaksCache !== null) {
            return $this->submittedBreaksCache;
        }

        $breakIns = $this->input('new_break_in', []);
        $breakOuts = $this->input('new_break_out', []);

        $rows = [];
        foreach (array_keys($breakIns) as $index) {
            $breakIn = $breakIns[$index] ?: null;
            $breakOut = ($breakOuts[$index] ?? null) ?: null;

            if ($breakIn || $breakOut) {
                $rows[$index] = ['break_in' => $breakIn, 'break_out' => $breakOut];
            }
        }

        return $this->submittedBreaksCache = $rows;
    }
}
