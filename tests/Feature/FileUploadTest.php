<?php

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Survey;
use App\Models\User;
use App\Support\AnswerFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FileUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(AnswerFiles::disk());
    }

    private function survey(bool $required = true, ?User $owner = null): Survey
    {
        return Survey::create([
            'user_id' => ($owner ?? User::factory()->create())->id,
            'title' => 'Con adjunto',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [
                ['id' => 'f0', 'kind' => 'q_file', 'x' => 0, 'y' => 0, 'w' => 300,
                    'props' => ['html' => 'Adjuntá tu CV', 'required' => $required]],
            ]],
        ]);
    }

    private function enviar(Survey $s, array $archivos = [], array $answers = [])
    {
        return $this->post(
            route('surveys.public.submit', $s->share_token),
            ['answers' => $answers] + ['answers' => $answers],
            [],
            ['answers' => $archivos]
        );
    }

    public function test_it_stores_the_file_and_records_its_name(): void
    {
        $survey = $this->survey();

        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => UploadedFile::fake()->create('curriculum.pdf', 120, 'application/pdf')],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $answer = Answer::where('block_id', 'f0')->firstOrFail();
        $datos = AnswerFiles::decode($answer->value);

        $this->assertSame('curriculum.pdf', $datos['name']);
        Storage::disk(AnswerFiles::disk())->assertExists($datos['path']);
    }

    public function test_the_stored_name_is_not_the_one_the_user_sent(): void
    {
        $survey = $this->survey();

        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => UploadedFile::fake()->create('../../evil.pdf', 10, 'application/pdf')],
        ]);

        $datos = AnswerFiles::decode(Answer::where('block_id', 'f0')->firstOrFail()->value);

        // El nombre en disco es aleatorio: un nombre malicioso no toca la ruta
        $this->assertStringNotContainsString('..', $datos['path']);
        $this->assertStringNotContainsString('evil', $datos['path']);
    }

    public function test_a_disallowed_extension_is_rejected(): void
    {
        $survey = $this->survey();

        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => UploadedFile::fake()->create('script.php', 10)],
        ])->assertSessionHasErrors('answers.0');

        $this->assertDatabaseCount('responses', 0);
    }

    public function test_a_file_over_the_limit_is_rejected(): void
    {
        $survey = $this->survey();

        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => UploadedFile::fake()->create('grande.pdf', AnswerFiles::maxKb() + 1024)],
        ])->assertSessionHasErrors('answers.0');
    }

    public function test_a_required_file_cannot_be_skipped(): void
    {
        $this->post(route('surveys.public.submit', $this->survey()->share_token), ['answers' => []])
            ->assertSessionHasErrors('answers.0');
    }

    public function test_an_optional_file_may_be_skipped(): void
    {
        $this->post(route('surveys.public.submit', $this->survey(false)->share_token), ['answers' => []])
            ->assertSessionHasNoErrors();
    }

    public function test_nothing_is_written_to_disk_when_validation_fails(): void
    {
        $survey = $this->survey();

        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => UploadedFile::fake()->create('script.php', 10)],
        ]);

        $this->assertEmpty(Storage::disk(AnswerFiles::disk())->allFiles());
    }

    public function test_only_the_owner_can_download_the_file(): void
    {
        $owner = User::factory()->create();
        $survey = $this->survey(true, $owner);

        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')],
        ]);

        $answer = Answer::where('block_id', 'f0')->firstOrFail();

        $this->actingAs(User::factory()->create())
            ->get(route('results.file', [$survey, $answer]))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('results.file', [$survey, $answer]))
            ->assertOk()
            ->assertDownload('cv.pdf');
    }

    /**
     * La pagina de resultados no estaba cubierta por ningun test que la
     * RENDERIZARA, y por eso un select mal armado la rompio entera sin que la
     * suite dijera nada. Dos veces.
     */
    public function test_the_results_page_renders_with_a_file_answer(): void
    {
        $owner = User::factory()->create();
        $survey = $this->survey(true, $owner);

        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => UploadedFile::fake()->create('cv.pdf', 240, 'application/pdf')],
        ]);

        $this->actingAs($owner)
            ->get(route('results.show', $survey))
            ->assertOk()
            ->assertSee('cv.pdf')
            ->assertDontSee('Undefined', false);
    }

    public function test_the_csv_shows_the_file_name_not_the_path(): void
    {
        $owner = User::factory()->create();
        $survey = $this->survey(true, $owner);

        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')],
        ]);

        $r = $this->actingAs($owner)->get(route('results.export', $survey));
        $r->assertOk();

        ob_start();
        $r->baseResponse->sendContent();
        $csv = ob_get_clean();

        $this->assertStringContainsString('cv.pdf', $csv);
        $this->assertStringNotContainsString('survey-files/', $csv);
    }

    public function test_deleting_the_survey_removes_its_files(): void
    {
        $owner = User::factory()->create();
        $survey = $this->survey(true, $owner);

        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')],
        ]);

        $this->assertNotEmpty(Storage::disk(AnswerFiles::disk())->allFiles());

        $this->actingAs($owner)->delete(route('surveys.destroy', $survey));

        $this->assertEmpty(Storage::disk(AnswerFiles::disk())->allFiles());
    }

    public function test_an_answer_from_another_survey_cannot_be_downloaded(): void
    {
        $owner = User::factory()->create();
        $survey = $this->survey(true, $owner);
        $otra = $this->survey(true, $owner);

        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')],
        ]);

        $answer = Answer::where('block_id', 'f0')->firstOrFail();

        // El id de respuesta es de otra encuesta: no alcanza con ser dueno
        $this->actingAs($owner)
            ->get(route('results.file', [$otra, $answer]))
            ->assertNotFound();
    }
}
