<?php
declare(strict_types=1);

require_once __DIR__ . '/fpdf/fpdf.php';

/** O FPDF só aceita Windows-1252. */
function pdf_txt(mixed $valor): string
{
    return mb_convert_encoding((string) ($valor ?? ''), 'Windows-1252', 'UTF-8');
}

function pdf_dinheiro(mixed $valor): string
{
    return number_format((float) $valor, 2, ',', '.') . ' MT';
}

function pdf_data(?string $data, bool $hora = false): string
{
    return $data ? date($hora ? 'd/m/Y H:i' : 'd/m/Y', strtotime($data)) : '-';
}

class PdfDocumento extends FPDF
{
    public function __construct(private array $config, private string $titulo)
    {
        parent::__construct('P', 'mm', 'A4');
        $this->SetMargins(15, 15, 15);
        $this->SetAutoPageBreak(true, 22);
        $this->AliasNbPages();
        $this->SetTitle($titulo, true);
        $this->AddPage();
    }

    public function Header(): void
    {
        $x = 15;
        $logo = $this->config['logotipo'] ?? '';
        $caminho = dirname(__DIR__) . '/' . $logo;

        if ($logo !== '' && is_file($caminho) && ($medidas = @getimagesize($caminho))) {
            try {
                // Cabe numa caixa de 45 x 18 mm sem deformar.
                $escala = min(45 / $medidas[0], 18 / $medidas[1]);
                $largura = $medidas[0] * $escala;
                $this->Image($caminho, 15, 12, $largura, $medidas[1] * $escala);
                $x = 15 + $largura + 5;
            } catch (Throwable $e) {
                error_log('Logotipo ignorado no PDF: ' . $e->getMessage());
            }
        }

        $this->SetXY($x, 13);
        $this->SetFont('Helvetica', 'B', 14);
        $this->Cell(0, 7, pdf_txt($this->config['nome_instituicao'] ?? 'SisClinic VMC'), 0, 2);
        $this->SetFont('Helvetica', '', 9);
        $contactos = array_filter([
            $this->config['endereco'] ?? '',
            $this->config['telefone'] ?? '',
            $this->config['email'] ?? '',
        ]);
        $this->Cell(0, 5, pdf_txt(implode('  |  ', $contactos)), 0, 2);
        $this->Line(15, 33, 195, 33);
        $this->SetXY(15, 38);
        $this->SetFont('Helvetica', 'B', 13);
        $this->Cell(0, 7, pdf_txt($this->titulo), 0, 1, 'C');
        $this->Ln(3);
    }

    public function Footer(): void
    {
        $this->SetY(-15);
        $this->SetFont('Helvetica', 'I', 8);
        $this->Cell(0, 5, pdf_txt('Emitido em ' . date('d/m/Y H:i')), 0, 0, 'L');
        $this->Cell(0, 5, pdf_txt('Página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'R');
    }

    public function campo(string $rotulo, mixed $valor): void
    {
        $this->SetFont('Helvetica', 'B', 10);
        $this->Cell(45, 6, pdf_txt($rotulo . ':'));
        $this->SetFont('Helvetica', '', 10);
        $this->MultiCell(0, 6, pdf_txt($valor === null || $valor === '' ? '-' : $valor));
    }

    public function seccao(string $titulo): void
    {
        $this->Ln(3);
        $this->SetFont('Helvetica', 'B', 11);
        $this->SetFillColor(235, 240, 245);
        $this->Cell(0, 7, pdf_txt($titulo), 0, 1, 'L', true);
        $this->Ln(1);
    }

    public function paragrafo(mixed $texto): void
    {
        $this->SetFont('Helvetica', '', 10);
        $this->MultiCell(0, 5.5, pdf_txt($texto));
    }

    /** Linha de tabela; a primeira coluna é cortada se não couber. */
    public function linha(array $larguras, array $valores, bool $cabecalho = false): void
    {
        $this->SetFont('Helvetica', $cabecalho ? 'B' : '', 9);
        foreach ($valores as $i => $valor) {
            $texto = pdf_txt($valor);
            while (strlen($texto) > 1 && $this->GetStringWidth($texto) > $larguras[$i] - 2) {
                $texto = substr($texto, 0, -1);
            }
            $this->Cell($larguras[$i], 7, $texto, 1, 0, $i === 0 ? 'L' : 'R');
        }
        $this->Ln();
    }

    public function assinatura(string $quem): void
    {
        $this->Ln(18);
        $this->SetFont('Helvetica', '', 10);
        $this->Cell(0, 5, '________________________________', 0, 1, 'C');
        $this->Cell(0, 5, pdf_txt($quem), 0, 1, 'C');
    }
}
