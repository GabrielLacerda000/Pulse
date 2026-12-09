<?php

use App\Actions\LoadCompanyKnowledgeAction;
use App\Models\CompanyKnowledge;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

/**
 * A minimal, valid one-page PDF showing the given lines. Without lines the page
 * only holds a drawing, like a scanned document with no text layer.
 *
 * @param  list<string>  $lines
 */
function fakePdf(array $lines = [], string $name = 'catalogo.pdf'): UploadedFile
{
    $stream = $lines === []
        ? '10 10 100 100 re f'
        : 'BT /F1 12 Tf 14 TL 72 720 Td '.implode(' T* ', array_map(
            fn (string $line): string => '('.addcslashes($line, '()\\').') Tj',
            $lines,
        )).' ET';

    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
    ];

    $pdf = "%PDF-1.4\n";
    $offsets = '';

    foreach ($objects as $index => $object) {
        $offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
        $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
    }

    $xref = strlen($pdf);
    $pdf .= "xref\n0 6\n0000000000 65535 f \n".$offsets;
    $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";

    return UploadedFile::fake()->createWithContent($name, $pdf);
}

/** The whole Company knowledge as the Agent receives it. */
function companyKnowledgeOf(User $user): string
{
    return app(LoadCompanyKnowledgeAction::class)->execute($user);
}

test('guests are redirected to the login page', function () {
    $this->put(route('agent.knowledge.update'), ['content' => 'Oi'])->assertRedirect(route('login'));
    $this->post(route('agent.knowledge.documents.store'))->assertRedirect(route('login'));
});

describe('as an authenticated user', function () {
    beforeEach(function () {
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    });

    test('there is no Company knowledge to begin with', function () {
        $this->get(route('agent.edit'))->assertInertia(fn ($page) => $page
            ->where('knowledge.text', null)
            ->where('knowledge.documents', [])
            ->where('knowledge.characters', 0)
            ->where('knowledge.maxCharacters', 50000));

        expect(companyKnowledgeOf($this->user))->toBe('');
    });

    test('Company knowledge can be written as text', function () {
        $this->put(route('agent.knowledge.update'), ['content' => "Abrimos às 9h.\r\nFechamos às 18h."])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('agent.edit'));

        $this->get(route('agent.edit'))->assertInertia(fn ($page) => $page
            ->where('knowledge.text', "Abrimos às 9h.\nFechamos às 18h."));

        expect(companyKnowledgeOf($this->user))->toBe("Abrimos às 9h.\nFechamos às 18h.");
    });

    test('saving again replaces the written text and saving it blank removes it', function () {
        $this->put(route('agent.knowledge.update'), ['content' => 'Primeira versão']);
        $this->put(route('agent.knowledge.update'), ['content' => 'Segunda versão']);

        expect(companyKnowledgeOf($this->user))->toBe('Segunda versão');

        $this->put(route('agent.knowledge.update'), ['content' => ''])->assertSessionHasNoErrors();

        expect(companyKnowledgeOf($this->user))->toBe('')
            ->and(CompanyKnowledge::query()->count())->toBe(0);
    });

    test('the text of a PDF is extracted at upload and can be reviewed', function () {
        $this->post(route('agent.knowledge.documents.store'), ['file' => fakePdf(['Corte masculino: R$ 40', 'Barba: R$ 30'], 'precos.pdf')])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('agent.edit'));

        $this->get(route('agent.edit'))->assertInertia(fn ($page) => $page
            ->has('knowledge.documents', 1)
            ->where('knowledge.documents.0.file_name', 'precos.pdf')
            ->where('knowledge.documents.0.content', "Corte masculino: R$ 40\nBarba: R$ 30"));
    });

    test('the whole Company knowledge is the written text followed by each PDF', function () {
        $this->post(route('agent.knowledge.documents.store'), ['file' => fakePdf(['Barba: R$ 30'], 'precos.pdf')]);
        $this->put(route('agent.knowledge.update'), ['content' => 'Somos uma barbearia.']);
        $this->post(route('agent.knowledge.documents.store'), ['file' => fakePdf(['Rua das Flores, 10'], 'endereco.pdf')]);

        expect(companyKnowledgeOf($this->user))->toBe(
            "Somos uma barbearia.\n\n## precos.pdf\n\nBarba: R$ 30\n\n## endereco.pdf\n\nRua das Flores, 10"
        );
    });

    test('a PDF with no extractable text is rejected with an explanation', function () {
        $this->post(route('agent.knowledge.documents.store'), ['file' => fakePdf()])
            ->assertSessionHasErrors(['file' => 'Não encontramos texto neste PDF. Documentos digitalizados (fotos de páginas) não são aceitos: envie um PDF com texto selecionável ou escreva o conteúdo no campo de texto.']);

        expect(CompanyKnowledge::query()->count())->toBe(0);
    });

    test('a PDF that cannot be read is rejected with an explanation', function () {
        Log::spy();
        Log::shouldReceive('channel')->with('campaigns')->andReturn($channel = Mockery::spy());

        $this->post(route('agent.knowledge.documents.store'), ['file' => UploadedFile::fake()->createWithContent('quebrado.pdf', "%PDF-1.4\nlixo")])
            ->assertSessionHasErrors(['file' => 'Não foi possível ler este PDF. Verifique se o arquivo não está corrompido ou protegido por senha.']);

        expect(CompanyKnowledge::query()->count())->toBe(0);

        $channel->shouldHaveReceived('warning')->withArgs(fn (string $event, array $context): bool => $event === 'agent.knowledge.pdf_unreadable'
            && $context['user_id'] === $this->user->id);
    });

    test('only PDF files are accepted', function () {
        $this->post(route('agent.knowledge.documents.store'), ['file' => UploadedFile::fake()->createWithContent('notas.txt', 'oi')])
            ->assertSessionHasErrors(['file' => 'Envie um arquivo PDF.']);
    });

    test('a PDF file over 2 MB is rejected and the user is told', function () {
        $this->post(route('agent.knowledge.documents.store'), ['file' => UploadedFile::fake()->create('grande.pdf', 2049, 'application/pdf')])
            ->assertSessionHasErrors(['file' => 'O PDF passa do limite de 2 MB.']);
    });

    test('written text over the ceiling is rejected and the user is told', function () {
        $this->put(route('agent.knowledge.update'), ['content' => str_repeat('é', 50001)])
            ->assertSessionHasErrors(['content' => 'O conhecimento da empresa passaria do limite de 50.000 caracteres (50.001 no total). Reduza o texto ou remova um PDF.']);

        expect(companyKnowledgeOf($this->user))->toBe('');
    });

    test('the ceiling counts the written text and the PDFs together', function () {
        CompanyKnowledge::factory()->pdf()->create(['content' => str_repeat('a', 49990)]);

        $this->post(route('agent.knowledge.documents.store'), ['file' => fakePdf(['Mais de dez caracteres'])])
            ->assertSessionHasErrors(['file' => 'O conhecimento da empresa passaria do limite de 50.000 caracteres (50.012 no total). Reduza o texto ou remova um PDF.']);

        $this->put(route('agent.knowledge.update'), ['content' => str_repeat('b', 10)])->assertSessionHasNoErrors();
        $this->put(route('agent.knowledge.update'), ['content' => str_repeat('b', 11)])->assertSessionHasErrors('content');

        expect(CompanyKnowledge::query()->count())->toBe(2);
    });

    test('a PDF can be removed', function () {
        $document = CompanyKnowledge::factory()->pdf()->create();

        $this->delete(route('agent.knowledge.documents.destroy', $document))->assertRedirect(route('agent.edit'));

        expect(CompanyKnowledge::query()->count())->toBe(0);
    });

    test('the written text is not removed as if it were a PDF', function () {
        $text = CompanyKnowledge::factory()->create();

        $this->delete(route('agent.knowledge.documents.destroy', $text))->assertNotFound();

        expect(CompanyKnowledge::query()->count())->toBe(1);
    });

    test('another user\'s Company knowledge is neither shown, changed nor returned', function () {
        $other = User::factory()->create();
        $text = CompanyKnowledge::factory()->create(['user_id' => $other->id, 'content' => 'Segredo']);
        $document = CompanyKnowledge::factory()->pdf()->create(['user_id' => $other->id]);

        $this->put(route('agent.knowledge.update'), ['content' => 'Meu texto']);
        $this->delete(route('agent.knowledge.documents.destroy', $document))->assertNotFound();

        $this->get(route('agent.edit'))->assertInertia(fn ($page) => $page
            ->where('knowledge.text', 'Meu texto')
            ->where('knowledge.documents', []));

        expect(companyKnowledgeOf($this->user))->toBe('Meu texto')
            ->and(CompanyKnowledge::withoutGlobalScopes()->find($text->id)?->content)->toBe('Segredo')
            ->and(CompanyKnowledge::withoutGlobalScopes()->find($document->id))->not->toBeNull();
    });
});

test('Company knowledge is returned for its owner even with nobody signed in', function () {
    $user = User::factory()->create();
    CompanyKnowledge::factory()->create(['user_id' => $user->id, 'content' => 'Do dono']);
    CompanyKnowledge::factory()->create(['content' => 'De outro']);

    expect(companyKnowledgeOf($user))->toBe('Do dono');
});
