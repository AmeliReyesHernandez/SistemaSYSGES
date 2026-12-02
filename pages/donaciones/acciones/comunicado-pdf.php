<?php
require_once __DIR__ . '/../../../vendor/autoload.php';

if (!class_exists('ComunicadoGESMujerPDF')) {
    class ComunicadoGESMujerPDF extends TCPDF {
        public function Header() {
            $headerImg = realpath(__DIR__ . '/../../../assets/img/membrete_header.jpg');
            if ($headerImg && file_exists($headerImg)) {
                $this->Image($headerImg, 12, 8, 186, 0, 'JPG', '', 'T', false, 300, '', false, false, 0, false, false, false);
            } else {
                $this->SetFont('helvetica', 'B', 15);
                $this->SetTextColor(114, 24, 150);
                $this->Cell(0, 10, 'GESMujer Oaxaca', 0, 1, 'C');
            }
        }

        public function Footer() {
            $autoPageBreak = $this->AutoPageBreak;
            $bMargin = $this->bMargin;
            $this->SetAutoPageBreak(false, 0);

            $footerImg = realpath(__DIR__ . '/../../../assets/img/membrete_footer.jpg');
            if ($footerImg && file_exists($footerImg)) {
                $this->Image($footerImg, 0, 277.3, 210, 0, 'JPG', '', '', false, 300, '', false, false, 0, false, false, false);
            }

            $this->SetAutoPageBreak($autoPageBreak, $bMargin);
        }
    }
}

/**
 * Construye un PDF oficial con membrete de GESMujer para comunicados, avisos o invitaciones personalizadas.
 */
function generarComunicadoPDF(array $opciones, string $dest = 'S', string $rutaSalida = 'Comunicado_GESMujer.pdf') {
    $saludoNombre = trim($opciones['saludoNombre'] ?? 'Donante');
    $asunto       = trim($opciones['asunto'] ?? 'Comunicado Institucional - GESMujer');
    $contenido    = trim($opciones['contenido'] ?? '');

    $meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $fechaHoy = 'Oaxaca de Juárez, Oaxaca a ' . date('j') . ' de ' . $meses[(int)date('n')] . ' de ' . date('Y');

    $saludoPila = !empty($saludoNombre) ? explode(' ', $saludoNombre)[0] : $saludoNombre;
    $textoLimpiado = str_replace(
        ['[Nombre del Donante]', '[Nombre]', '[nombre]', '{Nombre}'],
        $saludoPila ?: $saludoNombre,
        $contenido
    );

    $parrafos = preg_split("/(\r\n|\n|\r){2,}/", $textoLimpiado);
    $bloquesHtml = '';
    foreach ($parrafos as $p) {
        $pTrim = trim($p);
        if ($pTrim === '') continue;
        $pHtml = nl2br(htmlspecialchars($pTrim));
        $bloquesHtml .= '<p style="text-align: justify; margin-bottom: 13px; text-indent: 0;">' . $pHtml . '</p>';
    }

    $pdf = new ComunicadoGESMujerPDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('SYSGES - GESMujer');
    $pdf->SetAuthor('GESMujer Oaxaca');
    $pdf->SetTitle($asunto);
    $pdf->SetSubject($asunto);

    $pdf->SetMargins(20, 44, 20);
    $pdf->SetHeaderMargin(8);
    $pdf->SetFooterMargin(10);
    $pdf->SetAutoPageBreak(true, 26);
    $pdf->AddPage();

    $html = '
    <div style="font-family: helvetica, Arial, sans-serif; font-size: 10.5pt; color: #222222; line-height: 1.55;">
        <div style="text-align: right; margin-bottom: 18px; color: #333333; font-size: 10pt;">
            ' . htmlspecialchars($fechaHoy) . '
        </div>
        <div style="margin-bottom: 14px; font-size: 10.5pt; color: #111111;">
            <strong>' . htmlspecialchars($asunto) . '</strong>
        </div>
        ' . $bloquesHtml . '
        <div style="margin-top: 22px;">
            <p style="margin: 0 0 8px 0;">Atentamente,</p>
            <p style="margin: 0; line-height: 1.35;">
                <strong style="font-size: 11pt; color: #222222;">Grupo de Estudios sobre la Mujer Rosario Castellanos (GESMujer)</strong>
            </p>
        </div>
    </div>';

    $pdf->writeHTML($html, true, false, true, false, '');

    return $pdf->Output($rutaSalida, $dest);
}
