<?php
// Entrega en una petición los siete pasos que utiliza el asistente.
require_once __DIR__ . '/../../login/permisos_proyecto.php';
exigirAccesoProyecto(false, false);

header('Content-Type: text/html; charset=utf-8');

$pasos = [
    1 => 'formulario_municipio.php',
    2 => 'formulario_informacion.php',
    3 => 'formulario_fases.php',
    4 => 'formulario_documentos.php',
    5 => 'formulario_participacion.php',
    6 => 'formulario_noticias.php',
    7 => 'formulario_faqs.php'
];
?>
<?php foreach ($pasos as $numeroPaso => $archivoPaso): ?>
    <div class="wizard-paso d-none" data-step="<?= $numeroPaso ?>">
        <?php require __DIR__ . '/' . $archivoPaso; ?>
    </div>
<?php endforeach; ?>
