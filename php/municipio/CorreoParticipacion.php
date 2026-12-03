<?php
// ============================================================================
// CORREO DE PARTICIPACION POU
//
// Envía las respuestas de las encuestas al gestor y, si procede, al arquitecto.
// ============================================================================

use PHPMailer\PHPMailer\PHPMailer;

require_once(__DIR__ . '/../../lib/PHPMailer/src/Exception.php');
require_once(__DIR__ . '/../../lib/PHPMailer/src/PHPMailer.php');
require_once(__DIR__ . '/../../lib/PHPMailer/src/SMTP.php');

const NOMBRE_PORTAL_PARTICIPACION = 'POU';
const COLOR_CORREO_PARTICIPACION = '#540000';

/**
 * Convierte los booleanos devueltos por PostgreSQL.
 */
function booleanoCorreoParticipacion($valor)
{
    if (is_bool($valor)) {
        return $valor;
    }

    return in_array(
        strtolower(trim((string)$valor)),
        ['1', 't', 'true', 'yes', 'si', 'sí'],
        true
    );
}

/**
 * Prepara PHPMailer para los correos de participación.
 *
 * Conserva el servidor SMTP de la instalación.
 */
function crearCorreoParticipacionPOU()
{
    $mail = new PHPMailer(true);
    $mail->CharSet = 'UTF-8';
    $mail->isHTML(true);

    // Server settings
    $mail->SMTPDebug = 0;
    $mail->isSMTP();

    $mail->Host       = 'goterayotilio.malaga.es';
    $mail->SMTPAuth = false;
    $mail->SMTPSecure = '';
    $mail->SMTPAutoTLS = false;
    $mail->Port = 25;
    $mail->setFrom('idemap@malaga.es', NOMBRE_PORTAL_PARTICIPACION);

    return $mail;
}

/**
 * Envía primero al gestor y después una copia independiente al arquitecto.
 * Si el gestor falla no se envía la copia. Una copia fallida no invalida el
 * envío ya aceptado del gestor ni obliga a repetir el mensaje completo.
 */
function enviarCorreoParticipacion($mail, array $municipio)
{
    $correoGestor = trim((string)($municipio['correo_contacto_gestor'] ?? ''));
    $correoArquitecto = trim((string)($municipio['correo_contacto'] ?? ''));
    $contexto = $mail->FromName . ' - Correo de participación ' . ($municipio['cod_mun'] ?? '');

    // 1. El gestor es obligatorio y se comprueba en su propio envío SMTP.
    if (!filter_var($correoGestor, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('El municipio no tiene un correo de gestor válido.');
    }
    try {
        $mail->clearAllRecipients();
        $mail->addAddress($correoGestor);
        if (!$mail->send()) {
            throw new Exception($mail->ErrorInfo);
        }
        error_log($contexto . ' - SMTP aceptó gestor ' . $correoGestor . ' - ' . $mail->getLastMessageID());
    } catch (Throwable $error) {
        error_log($contexto . ' - Falló gestor ' . $correoGestor . ': ' . $error->getMessage());
        throw new Exception('No se ha podido enviar el mensaje al gestor. Inténtalo de nuevo más tarde.');
    }

    $resultado = ['gestor' => true, 'arquitecto' => null, 'advertencia' => ''];
    if (!booleanoCorreoParticipacion($municipio['enviar_docs_a_arquitecto'] ?? false)) {
        return $resultado;
    }
    if (strcasecmp($correoArquitecto, $correoGestor) === 0) {
        // Una misma dirección cumple ambos papeles sin recibir dos mensajes.
        $resultado['arquitecto'] = true;
        return $resultado;
    }

    // 2. Conservamos el contenido y los adjuntos; cambiamos solo el destinatario.
    try {
        if (!filter_var($correoArquitecto, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Correo de arquitecto no válido.');
        }
        $mail->clearAllRecipients();
        $mail->addAddress($correoArquitecto);
        if (!$mail->send()) {
            throw new Exception($mail->ErrorInfo);
        }
        $resultado['arquitecto'] = true;
        error_log($contexto . ' - SMTP aceptó arquitecto ' . $correoArquitecto . ' - ' . $mail->getLastMessageID());
    } catch (Throwable $error) {
        $resultado['arquitecto'] = false;
        $resultado['advertencia'] = 'El mensaje se ha enviado al gestor, pero no se ha podido enviar la copia al arquitecto.';
        error_log($contexto . ' - Falló copia al arquitecto ' . $correoArquitecto . ': ' . $error->getMessage());
    }
    return $resultado;
}

function escaparTextoCorreoParticipacion(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Tarjeta común del buzón y las encuestas. El bloque de contenido se prepara
 * en cada envío, con todos sus datos ya escapados.
 */
function crearCuerpoHtmlCorreoParticipacion(string $seccion, string $titulo, string $municipio, string $contenidoHtml): string
{
    $portal = NOMBRE_PORTAL_PARTICIPACION;
    $colorPortal = COLOR_CORREO_PARTICIPACION;
    $seccionSegura = escaparTextoCorreoParticipacion($seccion);
    $tituloSeguro = escaparTextoCorreoParticipacion($titulo);
    $municipioSeguro = escaparTextoCorreoParticipacion($municipio);

    return <<<HTML
    <!doctype html>
    <html lang="es">
    <body style="margin:0;padding:16px;background-color:#f3f5f8;font-family:Arial,sans-serif;color:#26364a;">
        <table role="presentation" align="center" width="100%" cellspacing="0" cellpadding="0"
               style="max-width:620px;background-color:#ffffff;border:1px solid #dce2ea;">
            <tr>
                <td style="padding:24px;background-color:{$colorPortal};color:#ffffff;">
                    <p style="margin:0 0 6px;font-size:14px;">{$seccionSegura}</p>
                    <h1 style="margin:0;font-size:24px;line-height:1.3;">{$tituloSeguro}</h1>
                </td>
            </tr>
            <tr>
                <td style="padding:24px;font-size:16px;line-height:1.5;word-wrap:break-word;overflow-wrap:anywhere;">
                    <p style="margin:0 0 18px;padding:12px;background-color:#f3f5f8;">
                        <strong>Municipio:</strong> {$municipioSeguro}<br>
                        <strong>Portal:</strong> {$portal}
                    </p>
                    {$contenidoHtml}
                </td>
            </tr>
        </table>
    </body>
    </html>
    HTML;
}

// El gestor recibe siempre el PDF. CorreoParticipacion usa la casilla del
// paso Datos generales para decidir si envía también una copia al arquitecto.
function enviarCorreoRespuestaFormulario(array $municipio, array $formulario, $referencia, $pdf)
{
    $mail = crearCorreoParticipacionPOU();
    $mail->Timeout = 10;
    $nombreMunicipio = (string)$municipio['nombre'];
    $portal = NOMBRE_PORTAL_PARTICIPACION;
    $tituloEncuesta = (string)$formulario['titulo'];
    $tituloCorreo = 'Nueva respuesta de participación';
    $seccion = 'Encuesta online';
    $nombreAdjunto = 'participacion-' . $referencia . '.pdf';
    $aviso = 'La respuesta completa se incluye en el PDF adjunto.';

    $encuestaSegura = escaparTextoCorreoParticipacion($tituloEncuesta);
    $referenciaSegura = escaparTextoCorreoParticipacion((string)$referencia);
    $adjuntoSeguro = escaparTextoCorreoParticipacion($nombreAdjunto);
    $contenidoHtml = <<<HTML
    <p style="margin:0 0 18px;">
        <strong>Encuesta:</strong> {$encuestaSegura}<br>
        <strong>Referencia:</strong> {$referenciaSegura}
    </p>
    <p style="margin:0;">{$aviso}</p>
    <p style="margin:20px 0 0;"><strong>Archivo adjunto:</strong> {$adjuntoSeguro}</p>
    HTML;

    $mail->Subject = preg_replace('/[\r\n]+/', ' ', "$tituloCorreo: $tituloEncuesta");
    $mail->Body = crearCuerpoHtmlCorreoParticipacion($seccion, $tituloCorreo, $nombreMunicipio, $contenidoHtml);
    $mail->AltBody = "$tituloCorreo\n$seccion\n\n"
        . "Municipio: $nombreMunicipio\nPortal: $portal\n\n"
        . "Encuesta: $tituloEncuesta\nReferencia: $referencia\n\n"
        . "$aviso\n\nArchivo adjunto: $nombreAdjunto";
    $mail->addStringAttachment($pdf, $nombreAdjunto, 'base64', 'application/pdf');

    return enviarCorreoParticipacion($mail, $municipio);
}
