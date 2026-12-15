<?php

namespace App\Http\Requests;

use App\Actions\CountSpreadsheetRowsAction;
use App\Actions\ParseLeadImportAction;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StoreLeadImportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string|Closure>>
     */
    public function rules(): array
    {
        return [
            'file' => ['bail', 'required', 'file', 'mimes:xlsx,csv,txt', 'max:10240', $this->withinRowLimit(...)],
        ];
    }

    /**
     * Turns away a spreadsheet with more rows than the import can hold in memory.
     *
     * @param  Closure(string): mixed  $fail
     */
    private function withinRowLimit(string $attribute, mixed $file, Closure $fail): void
    {
        if (! $file instanceof UploadedFile) {
            return;
        }

        $counter = app(CountSpreadsheetRowsAction::class);

        if ($counter->isTooLargeToCount($file)) {
            $fail(sprintf(
                'A planilha é grande demais para ser lida; o máximo é %s linhas. Divida o arquivo e envie de novo.',
                number_format(ParseLeadImportAction::MAX_ROWS, 0, ',', '.'),
            ));

            return;
        }

        $rows = $counter->execute($file);

        if ($rows > ParseLeadImportAction::MAX_ROWS) {
            $fail(sprintf(
                'A planilha tem %s linhas (contando as vazias ou só formatadas); o máximo é %s. Apague as linhas que sobram abaixo dos dados ou copie os dados para um arquivo novo.',
                number_format($rows, 0, ',', '.'),
                number_format(ParseLeadImportAction::MAX_ROWS, 0, ',', '.'),
            ));
        }
    }
}
