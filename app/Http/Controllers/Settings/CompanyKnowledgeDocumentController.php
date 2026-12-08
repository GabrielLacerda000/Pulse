<?php

namespace App\Http\Controllers\Settings;

use App\Actions\ExtractPdfTextAction;
use App\Actions\SaveCompanyKnowledgeAction;
use App\Concerns\LogsStructuredEvents;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\CompanyKnowledgeDocumentStoreRequest;
use App\Models\CompanyKnowledge;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

class CompanyKnowledgeDocumentController extends Controller
{
    use LogsStructuredEvents;

    /**
     * Extract the text of an uploaded PDF and keep only that: the file itself
     * is not stored.
     */
    public function store(
        CompanyKnowledgeDocumentStoreRequest $request,
        ExtractPdfTextAction $extractText,
        SaveCompanyKnowledgeAction $save,
    ): RedirectResponse {
        $user = $request->user();
        $file = $request->file('file');

        try {
            $content = $extractText->execute((string) $file->getContent());
        } catch (Throwable $exception) {
            $this->logEvent('agent.knowledge.pdf_unreadable', [
                'user_id' => $user->id,
                'exception_class' => $exception::class,
            ], 'warning');

            throw ValidationException::withMessages([
                'file' => 'Não foi possível ler este PDF. Verifique se o arquivo não está corrompido ou protegido por senha.',
            ]);
        }

        if ($content === '') {
            throw ValidationException::withMessages([
                'file' => 'Não encontramos texto neste PDF. Documentos digitalizados (fotos de páginas) não são aceitos: envie um PDF com texto selecionável ou escreva o conteúdo no campo de texto.',
            ]);
        }

        $knowledge = new CompanyKnowledge(['file_name' => Str::limit($file->getClientOriginalName(), 200, '')]);

        $save->execute($user, $knowledge, $content, 'file');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('PDF adicionado. Revise o texto extraído.')]);

        return to_route('agent.edit');
    }

    /**
     * Remove a PDF from the Company knowledge.
     */
    public function destroy(CompanyKnowledge $companyKnowledge): RedirectResponse
    {
        $this->authorize('delete', $companyKnowledge);

        abort_if($companyKnowledge->file_name === null, 404);

        $companyKnowledge->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('PDF removido.')]);

        return to_route('agent.edit');
    }
}
