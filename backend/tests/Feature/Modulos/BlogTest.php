<?php

namespace Tests\Feature\Modulos;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CasoConBase;

class BlogTest extends CasoConBase
{
    use ConSuperadmin;

    private const COMPLETO = ['titulo' => 'Peajes: ¿quién los paga?', 'categoria' => 'COSTOS', 'resumen' => 'Un resumen', 'cuerpo' => "## Uno\n\nTexto"];

    /** La base decide qué está publicado con su propio reloj: el de la prueba vuelve a la hora real. */
    private function entrarHoy(): void
    {
        $this->entrar();
        $this->travelBack();
    }

    private function crear(array $cambios = []): string
    {
        return $this->pedir('POST', '/superadmin/blog', $cambios + self::COMPLETO)->assertCreated()->json('data.id');
    }

    #[Test]
    #[TestWith(['GET', '/superadmin/blog'])]
    #[TestWith(['POST', '/superadmin/blog'])]
    #[TestWith(['GET', '/superadmin/blog/exportacion'])]
    #[TestWith(['POST', '/superadmin/blog/0198c0de-0000-7000-8000-000000000001/publicacion'])]
    #[TestWith(['GET', '/superadmin/blog/0198c0de-0000-7000-8000-000000000001/imagen'])]
    public function sin_ingresar_no_se_ve_ni_se_cambia_nada(string $metodo, string $ruta): void
    {
        $this->pedir($metodo, $ruta, [])->assertUnauthorized();
    }

    #[Test]
    public function un_borrador_no_sale_en_la_pagina_y_al_publicarlo_si(): void
    {
        $this->entrarHoy();
        $id = $this->crear();
        $slug = 'peajes-quien-los-paga';
        $this->getJson('/api/v1/sitio/blog')->assertOk()->assertJsonPath('data', []);
        $this->getJson("/api/v1/sitio/blog/{$slug}")->assertNotFound();

        $this->pedir('POST', "/superadmin/blog/{$id}/publicacion", [])->assertOk();
        $this->getJson('/api/v1/sitio/blog')->assertJsonPath('data.0.slug', $slug)->assertJsonPath('data.0.categoria.nombre', 'Costos')->assertJsonMissingPath('data.0.cuerpo');
        $this->getJson("/api/v1/sitio/blog/{$slug}")->assertOk()->assertJsonPath('data.cuerpo', "## Uno\n\nTexto")->assertJsonPath('data.otras', []);

        // Ya publicada, la dirección no cambia aunque cambie el título.
        $this->pedir('PUT', "/superadmin/blog/{$id}", ['titulo' => 'Otro título'] + self::COMPLETO)->assertOk();
        $this->getJson("/api/v1/sitio/blog/{$slug}")->assertJsonPath('data.titulo', 'Otro título');
        $this->pedir('PUT', "/superadmin/blog/{$id}", ['cuerpo' => ''] + self::COMPLETO)->assertUnprocessable()->assertJsonPath('error.codigo', 'ARTICULO_INCOMPLETO');

        $this->pedir('POST', "/superadmin/blog/{$id}/archivo")->assertConflict();
        $this->pedir('DELETE', "/superadmin/blog/{$id}/publicacion")->assertOk();
        $this->getJson("/api/v1/sitio/blog/{$slug}")->assertNotFound();
        $this->pedir('POST', "/superadmin/blog/{$id}/archivo")->assertOk();
        $this->pedir('GET', '/superadmin/blog')->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/superadmin/blog?estado=ARCHIVADO')->assertJsonPath('data.0.id', $id);
        $this->pedir('DELETE', "/superadmin/blog/{$id}/archivo")->assertOk();
        $this->assertSame(['PUBLICO_ARTICULO', 'CAMBIO_ARTICULO', 'RETIRO_ARTICULO', 'ARCHIVO_ARTICULO', 'RESTAURO_ARTICULO'],
            $this->plataforma()->table('superadmin_auditoria')->where('entidad', 'blog_articulo')->orderBy('fecha_hora')->orderBy('id')->pluck('accion')->all());
    }

    #[Test]
    public function un_articulo_programado_aparece_solo_cuando_llega_su_hora(): void
    {
        $this->entrarHoy();
        $id = $this->crear();
        $this->pedir('POST', "/superadmin/blog/{$id}/publicacion", ['fecha' => '2020-01-01T08:00'])->assertUnprocessable()->assertJsonPath('error.campo', 'fecha');
        $this->pedir('POST', "/superadmin/blog/{$id}/publicacion", ['fecha' => now('America/Lima')->addDays(2)->format('Y-m-d\TH:i')])->assertOk();
        $this->pedir('GET', '/superadmin/blog?estado=PROGRAMADO')->assertJsonPath('data.0.estado.nombre', 'Programado');
        $this->getJson('/api/v1/sitio/blog')->assertJsonPath('data', []);

        // El reloj que decide es el de la base: se adelanta la fecha en vez de viajar en el tiempo.
        DB::connection('pgsql_dueno')->table('blog_articulo')->update(['publicado_at' => now()->subHours(2)]);
        $this->getJson('/api/v1/sitio/blog')->assertJsonCount(1, 'data');
    }

    #[Test]
    public function dos_titulos_iguales_no_chocan_y_sin_texto_no_se_publica(): void
    {
        $this->entrarHoy();
        $this->crear();
        $id = $this->crear(['resumen' => null, 'cuerpo' => null]);
        $this->pedir('GET', "/superadmin/blog/{$id}")->assertJsonPath('data.slug', 'peajes-quien-los-paga-2');
        $r = $this->pedir('POST', "/superadmin/blog/{$id}/publicacion", [])->assertUnprocessable();
        $this->assertStringContainsString('el resumen y el texto', $r->json('error.mensaje'));
    }

    #[Test]
    public function la_imagen_se_redibuja_y_solo_es_publica_con_el_articulo(): void
    {
        Storage::fake(config('filesystems.default'));
        $this->entrarHoy();
        $id = $this->crear();
        $subir = fn (UploadedFile $f) => $this->pedir('POST', "/superadmin/blog/{$id}/imagen", ['imagen' => $f, 'imagen_texto' => 'Un camión en la carretera']);
        $subir(UploadedFile::fake()->image('foto.png', 1600, 1200))->assertOk();
        $nombre = $this->pedir('GET', "/superadmin/blog/{$id}")->json('data.imagen');
        $this->assertMatchesRegularExpression('/^[0-9a-z]{26}\.jpg$/', $nombre);
        [$ancho, $alto, $tipo] = getimagesizefromstring(Storage::disk()->get("sitio/blog/{$nombre}"));
        $this->assertSame([1200, 630, IMAGETYPE_JPEG], [$ancho, $alto, $tipo]);
        $this->pedir('GET', "/superadmin/blog/{$id}/imagen")->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->get("/api/v1/sitio/blog/imagenes/{$nombre}")->assertNotFound();
        $this->pedir('POST', "/superadmin/blog/{$id}/publicacion", [])->assertOk();
        $this->get("/api/v1/sitio/blog/imagenes/{$nombre}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $subir(UploadedFile::fake()->image('chica.jpg', 300, 200))->assertUnprocessable()->assertJsonPath('error.campo', 'imagen');
        $subir(UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo 1;'))->assertUnprocessable()->assertJsonPath('error.codigo', 'IMAGEN_NO_VALIDA');
        $this->pedir('DELETE', "/superadmin/blog/{$id}/imagen")->assertOk();
        $this->get("/api/v1/sitio/blog/imagenes/{$nombre}")->assertNotFound();
    }

    #[Test]
    public function la_lista_filtra_y_se_exporta(): void
    {
        $this->entrarHoy();
        $this->crear();
        $this->crear(['titulo' => 'Detracción', 'categoria' => 'TRIBUTARIO']);
        $this->pedir('GET', '/superadmin/blog?buscar=detraccion')->assertJsonPath('meta.total', 1);
        $this->pedir('GET', '/superadmin/blog?categoria=COSTOS&estado=BORRADOR')->assertJsonPath('meta.total', 1);
        $this->pedir('GET', '/superadmin/blog/exportacion')->assertOk()->assertDownload();
    }

    #[Test]
    public function la_app_no_puede_escribir_en_el_blog_aunque_lo_intente(): void
    {
        $this->expectExceptionMessage('permission denied');
        DB::table('blog_articulo')->insert(['slug' => 'x', 'titulo' => 'X', 'categoria' => 'COSTOS']);
    }
}
