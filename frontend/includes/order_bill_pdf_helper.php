<?php

function mhnz_bill_pdf_normalize_text(string $text): string
{
    $text = str_replace(["\r\n", "\r"], "\n", trim($text));

    if ($text === '') {
        return '';
    }

    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($converted !== false) {
            $text = $converted;
        }
    }

    return str_replace("\t", ' ', $text);
}

function mhnz_bill_pdf_escape_text(string $text): string
{
    $text = str_replace('\\', '\\\\', $text);
    $text = str_replace('(', '\(', $text);
    $text = str_replace(')', '\)', $text);

    return str_replace("\n", '\\n', $text);
}

function mhnz_bill_pdf_measure_text(string $text, float $fontSize): float
{
    $text = mhnz_bill_pdf_normalize_text($text);
    $units = 0.0;

    foreach (str_split($text) as $char) {
        if ($char === ' ') {
            $units += 278;
        } elseif (strpos("ilI.,:;!|`'\"", $char) !== false) {
            $units += 240;
        } elseif (strpos('mwMW@#%&', $char) !== false) {
            $units += 860;
        } elseif (ctype_upper($char)) {
            $units += 680;
        } elseif (ctype_lower($char) || ctype_digit($char)) {
            $units += 540;
        } else {
            $units += 500;
        }
    }

    return ($units / 1000) * $fontSize;
}

function mhnz_bill_pdf_wrap_text(string $text, float $fontSize, float $maxWidth): array
{
    $text = str_replace(["\r\n", "\r"], "\n", trim($text));
    if ($text === '') {
        return [];
    }

    $lines = [];
    foreach (explode("\n", $text) as $paragraph) {
        $paragraph = trim($paragraph);
        if ($paragraph === '') {
            continue;
        }

        $line = '';
        $words = preg_split('/\s+/u', $paragraph) ?: [];

        foreach ($words as $word) {
            $candidate = $line === '' ? $word : ($line . ' ' . $word);
            if (mhnz_bill_pdf_measure_text($candidate, $fontSize) <= $maxWidth) {
                $line = $candidate;
                continue;
            }

            if ($line !== '') {
                $lines[] = mhnz_bill_pdf_normalize_text($line);
                $line = '';
            }

            if (mhnz_bill_pdf_measure_text($word, $fontSize) <= $maxWidth) {
                $line = $word;
                continue;
            }

            $buffer = '';
            $characters = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($characters as $character) {
                $candidateCharacter = $buffer . $character;
                if ($buffer !== '' && mhnz_bill_pdf_measure_text($candidateCharacter, $fontSize) > $maxWidth) {
                    $lines[] = mhnz_bill_pdf_normalize_text($buffer);
                    $buffer = $character;
                } else {
                    $buffer = $candidateCharacter;
                }
            }
            $line = $buffer;
        }

        if ($line !== '') {
            $lines[] = mhnz_bill_pdf_normalize_text($line);
        }
    }

    return $lines;
}

function mhnz_bill_pdf_limit_lines(array $lines, int $maxLines, float $fontSize, float $maxWidth): array
{
    if (count($lines) <= $maxLines) {
        return $lines;
    }

    $lines = array_slice($lines, 0, $maxLines);
    $lastLine = rtrim((string) end($lines));

    while ($lastLine !== '' && mhnz_bill_pdf_measure_text($lastLine . '...', $fontSize) > $maxWidth) {
        $lastLine = rtrim(substr($lastLine, 0, -1));
    }

    $lines[$maxLines - 1] = $lastLine . '...';
    return $lines;
}

function mhnz_bill_pdf_number_to_words_under_thousand(int $number): string
{
    $ones = [
        0 => '',
        1 => 'one',
        2 => 'two',
        3 => 'three',
        4 => 'four',
        5 => 'five',
        6 => 'six',
        7 => 'seven',
        8 => 'eight',
        9 => 'nine',
        10 => 'ten',
        11 => 'eleven',
        12 => 'twelve',
        13 => 'thirteen',
        14 => 'fourteen',
        15 => 'fifteen',
        16 => 'sixteen',
        17 => 'seventeen',
        18 => 'eighteen',
        19 => 'nineteen',
    ];
    $tens = [
        2 => 'twenty',
        3 => 'thirty',
        4 => 'forty',
        5 => 'fifty',
        6 => 'sixty',
        7 => 'seventy',
        8 => 'eighty',
        9 => 'ninety',
    ];

    if ($number < 20) {
        return $ones[$number];
    }

    if ($number < 100) {
        $tenPart = $tens[(int) floor($number / 10)] ?? '';
        $unitPart = $ones[$number % 10] ?? '';
        return trim($tenPart . ($unitPart !== '' ? ' ' . $unitPart : ''));
    }

    $hundreds = $ones[(int) floor($number / 100)] . ' hundred';
    $remainder = $number % 100;

    return $remainder === 0 ? $hundreds : $hundreds . ' ' . mhnz_bill_pdf_number_to_words_under_thousand($remainder);
}

function mhnz_bill_pdf_number_to_words(int $number): string
{
    if ($number === 0) {
        return 'zero';
    }

    $parts = [];
    $scales = [
        10000000 => 'crore',
        100000 => 'lakh',
        1000 => 'thousand',
    ];

    foreach ($scales as $value => $label) {
        if ($number >= $value) {
            $count = (int) floor($number / $value);
            $parts[] = mhnz_bill_pdf_number_to_words_under_thousand($count) . ' ' . $label;
            $number %= $value;
        }
    }

    if ($number > 0) {
        $parts[] = mhnz_bill_pdf_number_to_words_under_thousand($number);
    }

    return trim(implode(' ', $parts));
}

function mhnz_bill_pdf_amount_to_words(float $amount): string
{
    $rupees = (int) floor($amount);
    $paise = (int) round(($amount - $rupees) * 100);

    if ($paise === 100) {
        $rupees++;
        $paise = 0;
    }

    $words = ucfirst(mhnz_bill_pdf_number_to_words($rupees)) . ' rupees';
    if ($paise > 0) {
        $words .= ' and ' . mhnz_bill_pdf_number_to_words($paise) . ' paise';
    }

    return $words . ' only';
}

function mhnz_bill_pdf_money(float $amount): string
{
    return 'Rs. ' . number_format($amount, 2);
}

function mhnz_bill_pdf_payment_label(string $paymentMethod): string
{
    return strtoupper(trim($paymentMethod)) === 'COD' ? 'Cash on Delivery' : 'Online Payment';
}

function mhnz_bill_pdf_status_label(string $status): string
{
    $status = trim($status);
    return $status === '' ? 'Pending' : ucwords(str_replace('_', ' ', strtolower($status)));
}

function mhnz_bill_pdf_build_bill_number(array $order): string
{
    $invoiceNumber = trim((string) ($order['invoice_number'] ?? ''));
    if ($invoiceNumber !== '') {
        return $invoiceNumber;
    }

    $createdAt = !empty($order['created_at']) ? strtotime((string) $order['created_at']) : time();
    return 'BILL-' . date('Ymd', $createdAt) . '-' . str_pad((string) ((int) ($order['id'] ?? 0)), 5, '0', STR_PAD_LEFT);
}

function mhnz_bill_pdf_unique_address_parts(array $parts): array
{
    $uniqueParts = [];
    $seen = [];

    foreach ($parts as $part) {
        $fragments = preg_split('/\s*,\s*/', (string) $part) ?: [];
        foreach ($fragments as $fragment) {
            $fragment = trim(preg_replace('/\s+/', ' ', (string) $fragment) ?? '');
            $fragment = trim($fragment, " ,");

            if ($fragment === '') {
                continue;
            }

            $key = strtolower(preg_replace('/[^a-z0-9]+/i', '', $fragment) ?? '');
            if ($key === '' || isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $uniqueParts[] = $fragment;
        }
    }

    return $uniqueParts;
}

function mhnz_bill_pdf_prepare_customer_address(array $order): string
{
    $rawAddress = str_replace(["\r\n", "\r"], "\n", trim((string) ($order['address'] ?? '')));
    $city = trim((string) ($order['city'] ?? ''));
    $state = trim((string) ($order['state'] ?? ''));
    $pincode = trim((string) ($order['pincode'] ?? ''));
    $landmark = trim((string) ($order['landmark'] ?? ''));

    $mainParts = [];
    $unitParts = [];
    $locationParts = [];
    $hasDetailedAddressLine = false;

    foreach (explode("\n", $rawAddress) as $line) {
        $line = trim($line);
        if ($line === '' || preg_match('/^(home|work|other)$/i', $line)) {
            continue;
        }

        $isUnitLine = preg_match('/^Flat\s*\/\s*Floor\s*:/i', $line) || preg_match('/^Building Name\s*:/i', $line);
        $isLandmarkLine = preg_match('/^Landmark\s*:/i', $line);

        $normalizedLine = preg_replace('/^Flat\s*\/\s*Floor\s*:\s*/i', '', $line);
        $normalizedLine = preg_replace('/^Building Name\s*:\s*/i', '', (string) $normalizedLine);
        $normalizedLine = preg_replace('/^Landmark\s*:\s*/i', '', (string) $normalizedLine);
        $normalizedLine = trim((string) $normalizedLine, " ,");

        if ($normalizedLine === '') {
            continue;
        }

        if (strpos($normalizedLine, ',') !== false || preg_match('/\d/', $normalizedLine)) {
            $hasDetailedAddressLine = true;
        }

        $hasStructuredLocation = $city !== '' || $state !== '' || $pincode !== '';
        $matchesStructuredLocation = false;
        foreach (array_filter([$city, $state, $pincode]) as $fragment) {
            if (stripos($normalizedLine, (string) $fragment) !== false) {
                $matchesStructuredLocation = true;
                break;
            }
        }

        if ($isUnitLine) {
            $unitParts[] = $normalizedLine;
            continue;
        }

        if ($isLandmarkLine) {
            $unitParts[] = $normalizedLine;
            continue;
        }

        if ($hasStructuredLocation && $matchesStructuredLocation) {
            $locationParts[] = $normalizedLine;
            continue;
        }

        $mainParts[] = $normalizedLine;
    }

    if (
        $hasDetailedAddressLine
        && count($mainParts) > 0
        && strpos($mainParts[0], ',') === false
        && !preg_match('/\d/', $mainParts[0])
    ) {
        array_shift($mainParts);
    }

    if ($landmark !== '') {
        $unitParts[] = $landmark;
    }

    $structuredLocationParts = array_filter([$city, $state]);
    if ($structuredLocationParts !== []) {
        $structuredLocation = implode(', ', $structuredLocationParts);
        if ($pincode !== '') {
            $structuredLocation .= ' - ' . $pincode;
        }
        $locationParts[] = $structuredLocation;
    } elseif ($pincode !== '') {
        $locationParts[] = $pincode;
    }

    $addressParts = mhnz_bill_pdf_unique_address_parts(array_merge($mainParts, $unitParts, $locationParts));

    return $addressParts !== [] ? implode(', ', $addressParts) : 'Address not available';
}

function mhnz_bill_pdf_brand_logo_path(): string
{
    $path = __DIR__ . '/frontenn_bill_header.jpg';
    return is_file($path) && is_readable($path) ? $path : '';
}

final class MhnzSimplePdfDocument
{
    private array $pages = [];
    private array $images = [];
    private int $currentPage = -1;
    public float $width;
    public float $height;

    public function __construct(float $width = 595.28, float $height = 841.89)
    {
        $this->width = $width;
        $this->height = $height;
    }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->currentPage = count($this->pages) - 1;
    }

    public function rect(float $x, float $topY, float $width, float $height, ?array $fillColor = null, ?array $strokeColor = null, float $lineWidth = 1.0): void
    {
        $this->ensurePage();
        $bottomY = $this->height - $topY - $height;

        $commands = ['q'];

        if ($fillColor !== null) {
            $commands[] = $this->formatColor($fillColor, false);
        }
        if ($strokeColor !== null) {
            $commands[] = $this->formatColor($strokeColor, true);
            $commands[] = $this->formatNumber($lineWidth) . ' w';
        }

        $commands[] = $this->formatNumber($x) . ' ' . $this->formatNumber($bottomY) . ' ' . $this->formatNumber($width) . ' ' . $this->formatNumber($height) . ' re';
        $commands[] = $fillColor !== null && $strokeColor !== null ? 'B' : ($fillColor !== null ? 'f' : 'S');
        $commands[] = 'Q';

        $this->append(implode("\n", $commands) . "\n");
    }

    public function line(float $x1, float $topY1, float $x2, float $topY2, array $strokeColor, float $lineWidth = 1.0): void
    {
        $this->ensurePage();

        $commands = [
            'q',
            $this->formatColor($strokeColor, true),
            $this->formatNumber($lineWidth) . ' w',
            $this->formatNumber($x1) . ' ' . $this->formatNumber($this->height - $topY1) . ' m',
            $this->formatNumber($x2) . ' ' . $this->formatNumber($this->height - $topY2) . ' l',
            'S',
            'Q',
        ];

        $this->append(implode("\n", $commands) . "\n");
    }

    public function text(float $x, float $topY, string $text, float $fontSize = 12.0, array $color = [0, 0, 0], string $font = 'regular', string $align = 'left', ?float $maxWidth = null): void
    {
        $this->ensurePage();

        $text = mhnz_bill_pdf_normalize_text($text);
        if ($text === '') {
            return;
        }

        if ($maxWidth !== null) {
            $textWidth = mhnz_bill_pdf_measure_text($text, $fontSize);
            if ($align === 'right') {
                $x += max(0, $maxWidth - $textWidth);
            } elseif ($align === 'center') {
                $x += max(0, ($maxWidth - $textWidth) / 2);
            }
        }

        $fontName = $font === 'bold' ? 'F2' : 'F1';
        $baselineY = $this->height - $topY - ($fontSize * 0.82);

        $commands = [
            'BT',
            $this->formatColor($color, false),
            '/' . $fontName . ' ' . $this->formatNumber($fontSize) . ' Tf',
            '1 0 0 1 ' . $this->formatNumber($x) . ' ' . $this->formatNumber($baselineY) . ' Tm',
            '(' . mhnz_bill_pdf_escape_text($text) . ') Tj',
            'ET',
        ];

        $this->append(implode("\n", $commands) . "\n");
    }

    public function image(float $x, float $topY, string $path, ?float $width = null, ?float $height = null): bool
    {
        $this->ensurePage();

        $image = $this->registerImage($path);
        if ($image === null) {
            return false;
        }

        if ($width === null && $height === null) {
            $width = (float) $image['width'];
            $height = (float) $image['height'];
        } elseif ($width === null) {
            $width = ((float) $height / (float) $image['height']) * (float) $image['width'];
        } elseif ($height === null) {
            $height = ((float) $width / (float) $image['width']) * (float) $image['height'];
        }

        $bottomY = $this->height - $topY - (float) $height;
        $commands = [
            'q',
            $this->formatNumber((float) $width) . ' 0 0 ' . $this->formatNumber((float) $height) . ' ' . $this->formatNumber($x) . ' ' . $this->formatNumber($bottomY) . ' cm',
            '/' . $image['alias'] . ' Do',
            'Q',
        ];

        $this->append(implode("\n", $commands) . "\n");
        return true;
    }

    public function output(): string
    {
        if ($this->pages === []) {
            $this->addPage();
        }

        $pageObjects = [];
        $contentObjects = [];
        $nextId = 5;

        foreach (array_keys($this->images) as $imageKey) {
            $this->images[$imageKey]['object_id'] = $nextId++;
        }

        foreach ($this->pages as $index => $content) {
            $contentObjects[$index] = $nextId++;
            $pageObjects[$index] = $nextId++;
        }

        $objectCount = $nextId - 1;

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Count ' . count($this->pages) . ' /Kids [' . implode(' ', array_map(static fn($id) => $id . ' 0 R', $pageObjects)) . '] >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Times-Roman /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Times-Bold /Encoding /WinAnsiEncoding >>';

        foreach ($this->images as $image) {
            $objects[(int) $image['object_id']] = '<< /Type /XObject /Subtype /Image /Width ' . (int) $image['width'] . ' /Height ' . (int) $image['height'] . ' /ColorSpace ' . $image['color_space'] . ' /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen((string) $image['data']) . " >>\nstream\n" . $image['data'] . "\nendstream";
        }

        $resourceParts = ['/Font << /F1 3 0 R /F2 4 0 R >>'];
        if ($this->images !== []) {
            $resourceParts[] = '/XObject << ' . implode(' ', array_map(
                static fn(array $image): string => '/' . $image['alias'] . ' ' . $image['object_id'] . ' 0 R',
                array_values($this->images)
            )) . ' >>';
        }
        $resourceDictionary = '<< ' . implode(' ', $resourceParts) . ' >>';

        foreach ($this->pages as $index => $content) {
            $contentId = $contentObjects[$index];
            $pageId = $pageObjects[$index];
            $stream = rtrim($content) . "\n";

            $objects[$contentId] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $this->formatNumber($this->width) . ' ' . $this->formatNumber($this->height) . '] /Resources ' . $resourceDictionary . ' /Contents ' . $contentId . ' 0 R >>';
        }

        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];

        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
        }

        $xrefPosition = strlen($pdf);
        $pdf .= "xref\n0 " . ($objectCount + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";

        for ($id = 1; $id <= $objectCount; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
        }

        $pdf .= "trailer\n<< /Size " . ($objectCount + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n" . $xrefPosition . "\n%%EOF";

        return $pdf;
    }

    private function ensurePage(): void
    {
        if ($this->currentPage < 0) {
            $this->addPage();
        }
    }

    private function append(string $command): void
    {
        $this->pages[$this->currentPage] .= $command;
    }

    private function registerImage(string $path): ?array
    {
        $resolvedPath = realpath($path);
        if ($resolvedPath === false || !is_file($resolvedPath) || !is_readable($resolvedPath)) {
            return null;
        }

        if (isset($this->images[$resolvedPath])) {
            return $this->images[$resolvedPath];
        }

        $info = @getimagesize($resolvedPath);
        if ($info === false || ($info['mime'] ?? '') !== 'image/jpeg') {
            return null;
        }

        $data = @file_get_contents($resolvedPath);
        if ($data === false) {
            return null;
        }

        $channels = (int) ($info['channels'] ?? 3);
        $this->images[$resolvedPath] = [
            'alias' => 'Im' . (count($this->images) + 1),
            'width' => (int) $info[0],
            'height' => (int) $info[1],
            'color_space' => $channels === 1 ? '/DeviceGray' : '/DeviceRGB',
            'data' => $data,
        ];

        return $this->images[$resolvedPath];
    }

    private function formatNumber(float $number): string
    {
        $formatted = number_format($number, 3, '.', '');
        $formatted = rtrim(rtrim($formatted, '0'), '.');
        return $formatted === '' ? '0' : $formatted;
    }

    private function formatColor(array $rgb, bool $stroke): string
    {
        $values = array_map(static function ($value): string {
            $value = max(0, min(255, (int) $value)) / 255;
            return number_format($value, 3, '.', '');
        }, $rgb);

        return implode(' ', $values) . ($stroke ? ' RG' : ' rg');
    }
}

function mhnz_order_bill_pdf_draw_table_header(MhnzSimplePdfDocument $pdf, float $y, array $columns): float
{
    $tableX = (float) $columns['description']['x'];
    $tableWidth = ($columns['amount']['x'] + $columns['amount']['width']) - $tableX;

    $pdf->rect($tableX, $y, $tableWidth, 28, [77, 7, 137], [77, 7, 137], 1.0);
    $pdf->text($columns['description']['x'] + 10, $y + 8, 'Description', 11, [255, 255, 255], 'bold');
    $pdf->text($columns['qty']['x'], $y + 8, 'Qty', 11, [255, 255, 255], 'bold', 'center', $columns['qty']['width']);
    $pdf->text($columns['rate']['x'], $y + 8, 'Unit Price', 11, [255, 255, 255], 'bold', 'right', $columns['rate']['width'] - 10);
    $pdf->text($columns['amount']['x'], $y + 8, 'Amount', 11, [255, 255, 255], 'bold', 'right', $columns['amount']['width'] - 10);

    return $y + 28;
}

function mhnz_order_bill_pdf_draw_intro(MhnzSimplePdfDocument $pdf, array $payload, int $pageNumber): float
{
    $margin = 36.0;
    $contentWidth = $pdf->width - ($margin * 2);

    if ($pageNumber > 1) {
        $pdf->rect($margin, 32, $contentWidth, 48, [21, 50, 83], [21, 50, 83], 1.0);
        $pdf->text($margin + 16, 44, 'MAHINZO CUSTOMER BILL', 15, [255, 255, 255], 'bold');
        $pdf->text($margin + 16, 61, 'Bill No: ' . $payload['bill_number'] . '   Order: ' . $payload['order_number'], 9.5, [224, 231, 255]);
        $pdf->text($margin, 44, 'Page ' . $pageNumber, 10, [255, 255, 255], 'bold', 'right', $contentWidth - 16);

        return mhnz_order_bill_pdf_draw_table_header($pdf, 102, $payload['columns']) + 10;
    }

    $pdf->rect($margin, 32, $contentWidth, 100, [77, 7, 137], [77, 7, 137], 1.0);
    $pdf->rect($margin, 132, $contentWidth, 6, [220, 139, 59], null);

    $headerLeftX = $margin + 18;
    $headerRightWidth = 186.0;
    $headerRightInset = 20.0;
    $headerRightX = $margin + $contentWidth - $headerRightInset - $headerRightWidth;
    $headerGap = 20.0;
    $headerLeftWidth = max(190.0, $headerRightX - $headerLeftX - $headerGap);

    $brandLogoPlaced = false;
    if ($payload['brand_logo_path'] !== '') {
        $brandLogoPlaced = $pdf->image($margin + 18, 42, $payload['brand_logo_path'], null, 24.0);
    }

    if (!$brandLogoPlaced) {
        $pdf->text($headerLeftX, 46, 'MAHINZO', 24, [255, 255, 255], 'bold');
    }

    $companyTopY = $brandLogoPlaced ? 76.0 : 72.0;
    $companyLineGap = 11.0;
    $companyAddressWidth = $headerLeftWidth;
    $companyAddressLines = mhnz_bill_pdf_limit_lines(
        mhnz_bill_pdf_wrap_text('23A, Old Busstand Road,Opp MMP Transport, Aruppukottai, Tamil Nadu - 626101', 9.3, $companyAddressWidth),
        2,
        9.3,
        $companyAddressWidth
    );
    $companySupportLines = mhnz_bill_pdf_limit_lines(
        mhnz_bill_pdf_wrap_text('Support: 9962 820 101  |  mahinzo2026@gmail.com', 9.0, $companyAddressWidth),
        1,
        9.0,
        $companyAddressWidth
    );

    $pdf->text($headerLeftX, $companyTopY, 'Mahin Retails Pvt Ltd', 10, [233, 239, 248], 'bold');
    $companyMetaY = $companyTopY + $companyLineGap;
    foreach ($companyAddressLines as $line) {
        $pdf->text($headerLeftX, $companyMetaY, $line, 9.3, [233, 239, 248]);
        $companyMetaY += 10.0;
    }
    foreach ($companySupportLines as $line) {
        $pdf->text($headerLeftX, $companyMetaY, $line, 9.0, [233, 239, 248]);
        $companyMetaY += 10.0;
    }

    $pdf->text($headerRightX, 46, 'CUSTOMER BILL', 15, [255, 255, 255], 'bold', $headerRightWidth);
    $pdf->text($headerRightX, 70, 'Bill No', 9.5, [210, 224, 245], 'bold');
    $pdf->text($headerRightX, 84, $payload['bill_number'], 11.5, [255, 255, 255], 'bold');
    $pdf->text($headerRightX, 96, 'Generated on ' . $payload['downloaded_at'], 9.2, [233, 239, 248]);

    $cardGap = 16.0;
    $leftWidth = 250.0;
    $rightWidth = $contentWidth - $leftWidth - $cardGap;
    $cardTop = 146.0;
    $cardHeight = 126.0;
    $rightX = $margin + $leftWidth + $cardGap;

    $pdf->rect($margin, $cardTop, $leftWidth, $cardHeight, [255, 255, 255], [218, 223, 231], 1.0);
    $pdf->rect($rightX, $cardTop, $rightWidth, $cardHeight, [255, 255, 255], [218, 223, 231], 1.0);

    $pdf->text($margin + 14, $cardTop + 12, 'Bill To', 11, [21, 50, 83], 'bold');

    $nameLines = mhnz_bill_pdf_limit_lines(
        mhnz_bill_pdf_wrap_text($payload['customer_name'], 14, $leftWidth - 28),
        2,
        14,
        $leftWidth - 28
    );
    $customerLineY = $cardTop + 28;
    foreach ($nameLines as $line) {
        $pdf->text($margin + 14, $customerLineY, $line, 13.4, [17, 24, 39], 'bold');
        $customerLineY += 15;
    }

    foreach ([$payload['customer_phone'], $payload['customer_email']] as $metaLine) {
        if ($metaLine === '') {
            continue;
        }

        $pdf->text($margin + 14, $customerLineY + 2, $metaLine, 9.4, [71, 85, 105]);
        $customerLineY += 11.5;
    }

    $addressLines = mhnz_bill_pdf_limit_lines(
        mhnz_bill_pdf_wrap_text($payload['customer_address'], 9.0, $leftWidth - 28),
        6,
        9.0,
        $leftWidth - 28
    );
    foreach ($addressLines as $line) {
        $pdf->text($margin + 14, $customerLineY + 4, $line, 9.0, [71, 85, 105]);
        $customerLineY += 10.5;
    }

    $pdf->text($rightX + 14, $cardTop + 12, 'Invoice Details', 11, [21, 50, 83], 'bold');
    $details = [
        'Order No' => $payload['order_number'],
        'Order Date' => $payload['order_date'],
        'Payment' => $payload['payment_method'],
        'Payment Status' => $payload['payment_status'],
        'Order Status' => $payload['order_status'],
    ];

    $detailY = $cardTop + 34;
    foreach ($details as $label => $value) {
        $pdf->text($rightX + 14, $detailY, $label, 9.8, [100, 116, 139], 'bold');
        $pdf->text($rightX + 110, $detailY, $value, 9.8, [17, 24, 39], 'bold');
        $detailY += 14;
    }

    $summaryTop = $cardTop + $cardHeight + 14.0;
    $pdf->rect($margin, $summaryTop, $contentWidth, 42, [255, 247, 237], [253, 186, 116], 1.0);
    $pdf->text($margin + 14, $summaryTop + 10, 'Total Amount', 10, [154, 52, 18], 'bold');
    $pdf->text($margin + 14, $summaryTop + 24, $payload['items_count'] . ' item(s)  |  ' . $payload['payment_status'] . '  |  ' . $payload['order_status'], 9.2, [146, 64, 14]);
    $pdf->text($margin + 330, $summaryTop + 9, mhnz_bill_pdf_money($payload['total_amount']), 17, [154, 52, 18], 'bold', 'right', $contentWidth - 344);

    return mhnz_order_bill_pdf_draw_table_header($pdf, $summaryTop + 64.0, $payload['columns']) + 8;
}

function mhnz_order_bill_pdf_build(array $order, array $items): string
{
    $lineSubtotal = 0.0;
    foreach ($items as &$item) {
        $item['qty'] = (float) ($item['qty'] ?? 0);
        $item['price'] = (float) ($item['price'] ?? 0);
        $item['line_total'] = isset($item['line_total']) ? (float) $item['line_total'] : ($item['qty'] * $item['price']);
        $lineSubtotal += $item['line_total'];
    }
    unset($item);

    $subtotal = (float) ($order['subtotal'] ?? 0);
    if ($subtotal <= 0) {
        $subtotal = $lineSubtotal > 0 ? $lineSubtotal : (float) ($order['total_amount'] ?? 0);
    }

    $taxAmount = (float) ($order['tax_amount'] ?? 0);
    $discountAmount = (float) ($order['discount_amount'] ?? 0);
    $deliveryCharges = (float) ($order['delivery_charges'] ?? 0);
    $totalAmount = (float) ($order['total_amount'] ?? ($subtotal + $taxAmount + $deliveryCharges - $discountAmount));
    $createdAt = !empty($order['created_at']) ? strtotime((string) $order['created_at']) : time();

    $orderNumber = mhnz_resolve_order_number(
        (int) ($order['id'] ?? 0),
        $order['created_at'] ?? null,
        $order['order_number'] ?? null
    );

    $payload = [
        'bill_number' => mhnz_bill_pdf_build_bill_number($order),
        'order_number' => $orderNumber,
        'order_date' => date('d M Y, h:i A', $createdAt),
        'downloaded_at' => date('d M Y, h:i A'),
        'customer_name' => trim((string) ($order['customer_name'] ?? 'Customer')),
        'customer_phone' => trim((string) ($order['customer_phone'] ?? '')),
        'customer_email' => trim((string) ($order['customer_email'] ?? '')),
        'customer_address' => mhnz_bill_pdf_prepare_customer_address($order),
        'payment_method' => mhnz_bill_pdf_payment_label((string) ($order['payment_method'] ?? '')),
        'payment_status' => mhnz_bill_pdf_status_label((string) ($order['payment_status'] ?? 'pending')),
        'order_status' => mhnz_bill_pdf_status_label((string) ($order['order_status'] ?? 'pending')),
        'brand_logo_path' => mhnz_bill_pdf_brand_logo_path(),
        'items_count' => count($items),
        'subtotal' => $subtotal,
        'tax_amount' => $taxAmount,
        'discount_amount' => $discountAmount,
        'delivery_charges' => $deliveryCharges,
        'total_amount' => $totalAmount,
        'amount_in_words' => mhnz_bill_pdf_amount_to_words($totalAmount),
        'columns' => [
            'description' => ['x' => 36.0, 'width' => 276.0],
            'qty' => ['x' => 312.0, 'width' => 55.0],
            'rate' => ['x' => 367.0, 'width' => 86.0],
            'amount' => ['x' => 453.0, 'width' => 106.0],
        ],
    ];

    $pdf = new MhnzSimplePdfDocument();
    $pageNumber = 0;
    $rowIndex = 0;
    $contentY = 0.0;
    $pageBottomLimit = 744.0;

    $startPage = function () use (&$pdf, &$pageNumber, &$contentY, $payload): void {
        $pdf->addPage();
        $pageNumber++;
        $contentY = mhnz_order_bill_pdf_draw_intro($pdf, $payload, $pageNumber);
    };

    $startPage();

    foreach ($items as $item) {
        $description = trim((string) ($item['product_name'] ?? 'Item'));
        $variantName = trim((string) ($item['variant_name'] ?? ''));
        if ($variantName !== '') {
            $description .= ' (' . $variantName . ')';
        }

        $descriptionLines = mhnz_bill_pdf_wrap_text($description, 10.5, $payload['columns']['description']['width'] - 18);
        if ($descriptionLines === []) {
            $descriptionLines = ['Order item'];
        }

        $rowHeight = max(30.0, 14.0 + (count($descriptionLines) * 13.0));
        if (($contentY + $rowHeight) > $pageBottomLimit) {
            $startPage();
        }

        $rowFill = $rowIndex % 2 === 0 ? [249, 250, 251] : [255, 255, 255];
        $tableX = $payload['columns']['description']['x'];
        $tableWidth = ($payload['columns']['amount']['x'] + $payload['columns']['amount']['width']) - $tableX;

        $pdf->rect($tableX, $contentY, $tableWidth, $rowHeight, $rowFill, [226, 232, 240], 0.8);
        $pdf->line($payload['columns']['qty']['x'], $contentY, $payload['columns']['qty']['x'], $contentY + $rowHeight, [226, 232, 240], 0.8);
        $pdf->line($payload['columns']['rate']['x'], $contentY, $payload['columns']['rate']['x'], $contentY + $rowHeight, [226, 232, 240], 0.8);
        $pdf->line($payload['columns']['amount']['x'], $contentY, $payload['columns']['amount']['x'], $contentY + $rowHeight, [226, 232, 240], 0.8);

        $lineY = $contentY + 10;
        foreach ($descriptionLines as $line) {
            $pdf->text($payload['columns']['description']['x'] + 10, $lineY, $line, 10.5, [15, 23, 42]);
            $lineY += 13;
        }

        $cellTextY = $contentY + max(8.0, ($rowHeight - 14.0) / 2);
        $qtyValue = abs($item['qty'] - round($item['qty'])) < 0.001 ? (string) (int) round($item['qty']) : number_format($item['qty'], 2);

        $pdf->text($payload['columns']['qty']['x'], $cellTextY, $qtyValue, 10.5, [15, 23, 42], 'bold', 'center', $payload['columns']['qty']['width']);
        $pdf->text($payload['columns']['rate']['x'], $cellTextY, mhnz_bill_pdf_money((float) $item['price']), 10.5, [15, 23, 42], 'regular', 'right', $payload['columns']['rate']['width'] - 10);
        $pdf->text($payload['columns']['amount']['x'], $cellTextY, mhnz_bill_pdf_money((float) $item['line_total']), 10.5, [15, 23, 42], 'bold', 'right', $payload['columns']['amount']['width'] - 10);

        $contentY += $rowHeight;
        $rowIndex++;
    }

    if (($contentY + 180) > 780) {
        $startPage();
    }

    $summaryTop = $contentY + 18;
    $leftBoxWidth = 300.0;
    $rightBoxWidth = 207.0;
    $rightBoxX = 352.0;

    $pdf->rect(36, $summaryTop, $leftBoxWidth, 126, [248, 250, 252], [203, 213, 225], 1.0);
    $pdf->text(50, $summaryTop + 12, 'Amount in Words', 11, [21, 50, 83], 'bold');

    $amountWordLines = mhnz_bill_pdf_limit_lines(
        mhnz_bill_pdf_wrap_text($payload['amount_in_words'], 10.5, $leftBoxWidth - 28),
        4,
        10.5,
        $leftBoxWidth - 28
    );
    $amountWordsY = $summaryTop + 32;
    foreach ($amountWordLines as $line) {
        $pdf->text(50, $amountWordsY, $line, 10.5, [15, 23, 42], 'bold');
        $amountWordsY += 13;
    }

    $noteLines = mhnz_bill_pdf_wrap_text(
        'This is a computer-generated customer bill. Keep this copy for payment reference, returns, and support.',
        9.2,
        $leftBoxWidth - 28
    );
    $noteY = $summaryTop + 86;
    foreach ($noteLines as $line) {
        $pdf->text(50, $noteY, $line, 9.2, [71, 85, 105]);
        $noteY += 11;
    }

    $pdf->rect($rightBoxX, $summaryTop, $rightBoxWidth, 126, [255, 247, 237], [253, 186, 116], 1.0);
    $pdf->text($rightBoxX + 14, $summaryTop + 12, 'Bill Summary', 11, [154, 52, 18], 'bold');

    $summaryRows = [
        ['label' => 'Subtotal', 'value' => mhnz_bill_pdf_money($payload['subtotal'])],
        ['label' => 'Tax', 'value' => mhnz_bill_pdf_money($payload['tax_amount'])],
        ['label' => 'Delivery', 'value' => mhnz_bill_pdf_money($payload['delivery_charges'])],
        ['label' => 'Discount', 'value' => '- ' . mhnz_bill_pdf_money(abs($payload['discount_amount']))],
    ];

    $summaryRowY = $summaryTop + 34;
    foreach ($summaryRows as $summaryRow) {
        $pdf->text($rightBoxX + 14, $summaryRowY, $summaryRow['label'], 9.8, [154, 52, 18], 'bold');
        $pdf->text($rightBoxX + 14, $summaryRowY, $summaryRow['value'], 9.8, [17, 24, 39], 'bold', 'right', $rightBoxWidth - 28);
        $summaryRowY += 17;
    }

    $pdf->line($rightBoxX + 14, $summaryTop + 103, $rightBoxX + $rightBoxWidth - 14, $summaryTop + 103, [253, 186, 116], 1.0);
    $pdf->text($rightBoxX + 14, $summaryTop + 108, 'Grand Total', 11.5, [124, 45, 18], 'bold');
    $pdf->text($rightBoxX + 14, $summaryTop + 108, mhnz_bill_pdf_money($payload['total_amount']), 12.5, [124, 45, 18], 'bold', 'right', $rightBoxWidth - 28);

    $footerTop = $summaryTop + 146;
    $pdf->line(36, $footerTop, 559, $footerTop, [203, 213, 225], 1.0);
    $pdf->text(36, $footerTop + 10, 'Thank you for shopping with Mahinzo.', 10, [21, 50, 83], 'bold');
    $pdf->text(36, $footerTop + 24, 'Need help with this bill? Call : 9962 820 101 or Email: mahinzo2026@gmail.com', 9.2, [71, 85, 105]);

    return $pdf->output();
}
