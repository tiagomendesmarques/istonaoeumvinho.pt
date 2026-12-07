<?php
/*
  Acrescenta uma linha por encomenda ao Google Sheets.
  Autentica-se com a conta de serviço do Cloud Run (istonaoeumvinho-run@...), pelo metadata server:
  não há chaves nem passwords. A folha tem de estar partilhada com essa conta como Editor.
*/
declare(strict_types=1);

function sheets_token(): string {
    $url = 'http://metadata.google.internal/computeMetadata/v1/instance/service-accounts/default/token'
        . '?scopes=https://www.googleapis.com/auth/spreadsheets';
    $ctx = stream_context_create(['http' => ['header' => "Metadata-Flavor: Google\r\n", 'timeout' => 3]]);
    $r = @file_get_contents($url, false, $ctx);
    $j = $r === false ? null : json_decode($r, true);
    if (empty($j['access_token'])) throw new RuntimeException('sem token da conta de serviço (metadata server)');
    return $j['access_token'];
}

/** Data/hora em Lisboa como número de série do Sheets (dias desde 30/12/1899), para ordenar e filtrar como data. */
function sheets_data(DateTimeInterface $dt): float {
    return round(($dt->getTimestamp() + $dt->getOffset()) / 86400 + 25569, 6);
}

/**
 * Escreve $linha na primeira linha vazia da aba (colunas A:L).
 * valueInputOption=RAW: o texto fica como texto (um nome a começar por "=" não vira fórmula).
 */
function sheets_acrescentar(string $sheetId, string $aba, array $linha): void {
    $url = 'https://sheets.googleapis.com/v4/spreadsheets/' . rawurlencode($sheetId)
        . '/values/' . rawurlencode($aba . '!A:L') . ':append?valueInputOption=RAW&insertDataOption=OVERWRITE';
    $ctx = stream_context_create(['http' => [
        'method'        => 'POST',
        'header'        => "Authorization: Bearer " . sheets_token() . "\r\nContent-Type: application/json\r\n",
        'content'       => json_encode(['values' => [$linha]], JSON_UNESCAPED_UNICODE),
        'timeout'       => 8,
        'ignore_errors' => true,
    ]]);
    $r = @file_get_contents($url, false, $ctx);
    $estado = isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m) ? (int)$m[1] : 0;
    if ($estado !== 200) throw new RuntimeException("Sheets API HTTP $estado: " . mb_substr((string)$r, 0, 300));
}
