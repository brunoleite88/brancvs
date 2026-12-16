<!DOCTYPE html>
<html lang="pt-BR">
@php
  $paisagem = (($doc['opcoes']['orientacao'] ?? 'paisagem') === 'paisagem');
  $alturaUtilMm = $paisagem ? 150 : 236;
  $alturaTopoPreMm = $paisagem ? 22 : 36;
  $alturaCentroPreMm = $paisagem ? 110 : 174;
  $alturaTopoRostoMm = $paisagem ? 14 : 24;
  $alturaCorpoRostoMm = $paisagem ? 116 : 178;
  $alturaRodapePreMm = $paisagem ? 18 : 26;
  $padTopRostoMm = $paisagem ? 2 : 6;
  $recuoNatureza = $paisagem ? '4mm 0 6mm 11cm' : '14mm 0 14mm 7cm';
  $marginSumarioTituloMm = $paisagem ? 6 : 12;
  $sumarioPaddingTd = $paisagem ? '2pt 0 1.5pt 0' : '3.5pt 0 2.5pt 0';
  $sumarioCapPadTop = $paisagem ? '5pt' : '8pt';
  $alturaTopoDivMm = $paisagem ? 28 : 40;
  $alturaCentroDivMm = $paisagem ? 96 : 158;
  $alturaRodapeDivMm = $paisagem ? 14 : 22;
  $tamanhoTituloDiv = $paisagem ? '24pt' : '26pt';
@endphp
<head>
  <meta charset="utf-8">
  <title>{{ $doc['titulo_documento'] }} - {{ $doc['plano']['nome'] }}</title>
  <style>
    @page {
      size: A4 {{ $paisagem ? 'landscape' : 'portrait' }};
      margin: 30mm 20mm 20mm 20mm;
    }

    body {
      font-family: "{{ $fontePdf ?? 'Arial' }}", sans-serif;
      font-size: 12pt;
      line-height: 1.5;
      color: #111111;
      margin: 0;
    }

    /* Elementos pré-textuais ABNT */
    .capa {
      page-break-after: always;
    }

    .folha-rosto {
      page-break-after: always;
    }

    table.pagina-pre {
      width: 100%;
      height: {{ $alturaUtilMm }}mm;
      border-collapse: collapse;
    }

    table.pagina-pre td {
      padding: 0;
      border: none;
    }

    .pre-topo {
      vertical-align: top;
      text-align: center;
      height: {{ $alturaTopoPreMm }}mm;
    }

    .folha-rosto .pre-topo {
      height: {{ $alturaTopoRostoMm }}mm;
    }

    .pre-centro {
      vertical-align: middle;
      text-align: center;
      height: {{ $alturaCentroPreMm }}mm;
    }

    .pre-rosto-corpo {
      vertical-align: middle;
      text-align: center;
      height: {{ $alturaCorpoRostoMm }}mm;
      padding-top: {{ $padTopRostoMm }}mm;
    }

    .pre-rodape {
      vertical-align: bottom;
      text-align: center;
      height: {{ $alturaRodapePreMm }}mm;
      font-size: 12pt;
      line-height: 1.35;
    }

    .orgao-capa {
      font-size: 12pt;
      font-weight: bold;
      text-transform: uppercase;
      line-height: 1.35;
    }

    .unidade-capa {
      font-size: 11pt;
      font-weight: normal;
      margin-top: 4pt;
    }

    .titulo-capa {
      font-size: 16pt;
      font-weight: bold;
      text-transform: uppercase;
      line-height: 1.35;
      margin: 0 0 10pt 0;
    }

    .subtitulo-capa {
      font-size: 13pt;
      font-weight: bold;
      line-height: 1.35;
      margin: 0;
    }

    .natureza-abnt {
      margin: {{ $recuoNatureza }};
      text-align: justify;
      font-size: 10pt;
      line-height: 1.25;
      color: #222222;
    }

    .ficha-titulo {
      font-size: 10pt;
      font-weight: bold;
      text-transform: uppercase;
      text-align: left;
      margin: 0 0 4pt 0;
    }

    /* Sumário ABNT (NBR 6027) */
    .sumario {
      padding-top: 2mm;
    }

    .sumario-titulo {
      font-size: 12pt;
      font-weight: bold;
      text-transform: uppercase;
      text-align: center;
      margin: 0 0 {{ $marginSumarioTituloMm }}mm 0;
    }

    table.sumario-tabela {
      width: 100%;
      border-collapse: collapse;
    }

    table.sumario-tabela td {
      padding: {{ $sumarioPaddingTd }};
      vertical-align: bottom;
      font-size: 12pt;
      line-height: 1.3;
      border-bottom: 0.75pt dotted #888888;
    }

    table.sumario-tabela tr.sumario-cap td {
      font-weight: bold;
      padding-top: {{ $sumarioCapPadTop }};
      color: #111111;
    }

    table.sumario-tabela tr.sumario-sub td.sumario-tit {
      padding-left: 8mm;
      font-weight: normal;
      color: #222222;
    }

    table.sumario-tabela td.sumario-pag {
      width: 14mm;
      text-align: right;
      white-space: nowrap;
      padding-left: 4mm;
    }

    /* Folha divisória estilizada por capítulo (#0F2B4C full-bleed via Canvas) */
    .divisoria {
      page-break-before: always;
      page-break-after: always;
      width: 100%;
      color: #ffffff;
    }

    table.divisoria-tabela {
      width: 100%;
      height: {{ $alturaUtilMm }}mm;
      border-collapse: collapse;
    }

    table.divisoria-tabela td {
      border: none;
      color: #ffffff;
    }

    .divisoria-topo {
      vertical-align: top;
      padding: 2mm 4mm 0 4mm;
      height: {{ $alturaTopoDivMm }}mm;
    }

    .divisoria-entidade {
      font-size: 9.5pt;
      letter-spacing: 1px;
      text-transform: uppercase;
      color: #b8cce0;
      margin-bottom: {{ $paisagem ? '4mm' : '8mm' }};
    }

    .divisoria-rotulo {
      font-size: 14pt;
      font-weight: bold;
      letter-spacing: 2px;
      text-transform: uppercase;
      color: #ffffff;
      margin-bottom: 4mm;
    }

    .divisoria-fio {
      width: 42mm;
      border-top: 1.5pt solid #6c90b8;
    }

    .divisoria-centro {
      vertical-align: middle;
      padding: 2mm 4mm;
      height: {{ $alturaCentroDivMm }}mm;
    }

    .divisoria-titulo {
      font-size: {{ $tamanhoTituloDiv }};
      font-weight: bold;
      text-transform: uppercase;
      line-height: 1.2;
      color: #ffffff;
      margin: 0 0 {{ $paisagem ? '7mm' : '12mm' }} 0;
    }

    .divisoria-roteiro {
      border-left: 2pt solid #6c90b8;
      padding-left: 6mm;
      margin-top: 4mm;
    }

    .divisoria-roteiro-label {
      font-size: 9pt;
      letter-spacing: 1.5px;
      text-transform: uppercase;
      color: #b8cce0;
      margin-bottom: 3mm;
    }

    .divisoria-roteiro-item {
      font-size: 12pt;
      line-height: 1.5;
      color: #eef4fa;
    }

    .divisoria-rodape {
      vertical-align: bottom;
      padding: 0 4mm 2mm 4mm;
      height: {{ $alturaRodapeDivMm }}mm;
      font-size: 9.5pt;
      color: #b8cce0;
    }

    /* Corpo textual ABNT (NBR 14724 / NBR 6024) */
    .capitulo-corpo {
    }

    h2.abnt-sec2 {
      font-size: 12pt;
      font-weight: bold;
      color: #111111;
      margin: 16pt 0 8pt 0;
      line-height: 1.35;
      page-break-after: avoid;
      text-align: left;
    }

    h2.abnt-sec2.primeira {
      margin-top: 0;
    }

    h3.abnt-sec3 {
      font-size: 12pt;
      font-weight: bold;
      color: #222222;
      margin: 12pt 0 6pt 0;
      line-height: 1.35;
      page-break-after: avoid;
      text-align: left;
    }

    p.abnt {
      font-size: 12pt;
      line-height: 1.5;
      text-indent: 1.25cm;
      text-align: justify;
      margin: 0 0 6pt 0;
    }

    p.abnt-sem-recuo {
      font-size: 12pt;
      line-height: 1.5;
      text-indent: 0;
      text-align: justify;
      margin: 0 0 6pt 0;
    }

    .nota-padrao {
      font-size: 10pt;
      line-height: 1.25;
      color: #444444;
      font-style: italic;
      margin: 0 0 8pt 0;
    }

    ul.abnt-lista {
      margin: 4pt 0 8pt 1.25cm;
      padding: 0 0 0 6mm;
      font-size: 12pt;
      line-height: 1.5;
    }

    ul.abnt-lista li {
      margin-bottom: 3pt;
      text-align: justify;
    }

    .eixo-bloco-abnt {
      margin-bottom: 10pt;
      page-break-inside: avoid;
    }

    .bloco-quadro-coeso {
      page-break-inside: avoid;
    }

    /* Legendas e fontes de Tabelas / Quadros (NBR 14724 / IBGE) */
    .legenda-tabela {
      font-size: 10pt;
      font-weight: bold;
      line-height: 1.2;
      color: #111111;
      margin: 10pt 0 4pt 0;
      page-break-after: avoid;
      text-align: left;
    }

    .fonte-tabela {
      font-size: 10pt;
      line-height: 1.2;
      color: #333333;
      margin: 3pt 0 12pt 0;
      page-break-before: avoid;
      text-align: left;
    }

    /* Quadros formais (grade fechada) */
    table.abnt-quadro {
      width: 100%;
      border-collapse: collapse;
      margin: 0;
    }

    table.abnt-quadro thead {
      display: table-header-group;
    }

    table.abnt-quadro th,
    table.abnt-quadro td {
      border: 0.75pt solid #333333;
      padding: 5pt 6pt;
      font-size: 10pt;
      line-height: 1.25;
      text-align: left;
      vertical-align: middle;
      color: #111111;
    }

    table.abnt-quadro thead th {
      text-align: center;
    }

    table.abnt-quadro th {
      background-color: #efefef;
      font-weight: bold;
    }

    /* Tabelas estatísticas/quantitativas ABNT/IBGE (laterais abertas) */
    table.abnt-tabela {
      width: 100%;
      border-collapse: collapse;
      margin: 0;
      border-top: 1.25pt solid #111111;
      border-bottom: 1.25pt solid #111111;
    }

    table.abnt-tabela thead {
      display: table-header-group;
    }

    table.abnt-tabela th,
    table.abnt-tabela td {
      border-left: none;
      border-right: none;
      border-top: none;
      border-bottom: 0.5pt solid #cccccc;
      padding: 5pt 6pt;
      font-size: 10pt;
      line-height: 1.25;
      vertical-align: middle;
      text-align: left;
      color: #111111;
    }

    table.abnt-tabela th {
      border-bottom: 1pt solid #111111;
      font-weight: bold;
      background-color: #ffffff;
      text-align: center;
    }

    table.abnt-tabela .num,
    table.abnt-quadro .num,
    table.abnt-tabela .center,
    table.abnt-quadro .center {
      text-align: center;
    }

    table.abnt-tabela .num,
    table.abnt-quadro .num {
      white-space: nowrap;
    }

    .detalhe-tabela {
      font-size: 9pt;
      line-height: 1.2;
      color: #333333;
      margin-top: 2pt;
    }

    .kr-linha {
      padding-left: 5mm;
      color: #222222;
    }

    ul.lista-celula {
      margin: 0;
      padding-left: 4.5mm;
      font-size: 9.5pt;
      line-height: 1.2;
    }

    ul.lista-celula li {
      margin-bottom: 2pt;
    }

    .mapa-visual-box {
      margin: 8pt 0 12pt 0;
      text-align: center;
      page-break-inside: avoid;
    }

    .mapa-visual-box img {
      max-width: 100%;
      max-height: {{ $paisagem ? '125mm' : '155mm' }};
      height: auto;
      display: inline-block;
    }
  </style>
</head>
<body>
@php
  $quadroNum = 0;
  $tabelaNum = 0;
  $orgaoUpper = mb_strtoupper((string) $doc['plano']['entidade_nome'], 'UTF-8');
  $localUpper = mb_strtoupper((string) ($doc['plano']['local_emissao'] ?? 'BRASIL'), 'UTF-8');
  $fonteRodape = 'Fonte: ' . ($doc['plano']['entidade_sigla'] ?: $doc['plano']['entidade_nome']) . ' / SIGMA (' . ($doc['plano']['ano_emissao'] ?? date('Y')) . ').';
@endphp

  {{-- CAPA (não contada e não numerada) --}}
  <div class="capa" data-no-num="1">
    <table class="pagina-pre" data-no-num="1">
      <tr>
        <td class="pre-topo" data-no-num="1">
          <div class="orgao-capa">
            {{ $orgaoUpper }}@if($doc['plano']['entidade_sigla']) ({{ $doc['plano']['entidade_sigla'] }})@endif
          </div>
          @if(!empty($doc['plano']['unidade_nome']))
            <div class="unidade-capa">
              {{ $doc['plano']['unidade_sigla'] ? $doc['plano']['unidade_sigla'] . ' – ' : '' }}{{ $doc['plano']['unidade_nome'] }}
            </div>
          @endif
        </td>
      </tr>
      <tr>
        <td class="pre-centro" data-no-num="1">
          <div class="titulo-capa">{{ mb_strtoupper($doc['titulo_documento'], 'UTF-8') }}</div>
          <div class="subtitulo-capa">{{ $doc['plano']['nome'] }}</div>
        </td>
      </tr>
      <tr>
        <td class="pre-rodape" data-no-num="1">
          <div>{{ $localUpper }}</div>
          <div>{{ $doc['plano']['ano_emissao'] ?? date('Y') }}</div>
        </td>
      </tr>
    </table>
  </div>

  {{-- FOLHA DE ROSTO / FICHA TÉCNICA (conta como pág. 1 ABNT, sem número impresso) --}}
  <div class="folha-rosto" data-no-num="1">
    <table class="pagina-pre" data-no-num="1">
      <tr>
        <td class="pre-topo" data-no-num="1">
          <div class="orgao-capa">
            {{ $orgaoUpper }}@if($doc['plano']['entidade_sigla']) ({{ $doc['plano']['entidade_sigla'] }})@endif
          </div>
        </td>
      </tr>
      <tr>
        <td class="pre-rosto-corpo" data-no-num="1">
          <div class="titulo-capa" style="font-size: 14pt;">{{ mb_strtoupper($doc['titulo_documento'], 'UTF-8') }}</div>
          <div class="subtitulo-capa" style="font-size: 12pt;">{{ $doc['plano']['nome'] }}</div>

          <div class="natureza-abnt" data-no-num="1">
            Documento oficial consolidador do Planejamento Estratégico Institucional da {{ $doc['plano']['entidade_nome'] }}@if($doc['plano']['entidade_sigla']) ({{ $doc['plano']['entidade_sigla'] }})@endif, reunindo contextualização histórica, referencial estratégico, diagnóstico situacional, arquitetura de objetivos e resultados-chave, desdobramento tático-operacional, projetos estruturantes e matriz de riscos para o ciclo {{ $doc['plano']['periodo_formatado'] }}.
          </div>

          <div class="ficha-titulo" data-no-num="1">Ficha Técnica do Planejamento</div>
          <table class="abnt-quadro" data-no-num="1">
            <tbody>
              <tr>
                <th style="width: 32%;">Unidade Responsável</th>
                <td>{{ $doc['plano']['unidade_nome'] ? ($doc['plano']['unidade_sigla'] ? $doc['plano']['unidade_sigla'] . ' – ' : '') . $doc['plano']['unidade_nome'] : $doc['plano']['entidade_nome'] }}</td>
              </tr>
              <tr>
                <th>Vigência do Ciclo</th>
                <td>{{ $doc['plano']['periodo_formatado'] }} ({{ $doc['plano']['situacao_ciclo'] }})</td>
              </tr>
              @if($doc['plano']['planejamento_superior_nome'])
                <tr>
                  <th>Planejamento Superior</th>
                  <td>{{ $doc['plano']['planejamento_superior_nome'] }}</td>
                </tr>
              @endif
              <tr>
                <th>Estrutura Estratégica</th>
                <td>{{ $doc['totais']['eixos'] }} eixos temáticos, {{ $doc['totais']['objetivos'] }} objetivos estratégicos e {{ $doc['totais']['krs'] }} resultados-chave (KRs)</td>
              </tr>
              <tr>
                <th>Desdobramento Setorial</th>
                <td>{{ $doc['totais']['planos_acao'] }} planos de ação em {{ $doc['totais']['unidades_executoras'] }} unidades ({{ $doc['totais']['entregas_planos'] }} entregas registradas)</td>
              </tr>
              @if($doc['opcoes']['incluir_projetos_estruturantes'])
                <tr>
                  <th>Projetos Estruturantes</th>
                  <td>{{ $doc['totais']['projetos_estruturantes'] }} projetos estruturantes e grupos transversais sugeridos</td>
                </tr>
              @endif
              @if(!empty($doc['opcoes']['incluir_riscos_estrategicos']))
                <tr>
                  <th>Gestão de Riscos</th>
                  <td>{{ $doc['totais']['riscos_estrategicos'] ?? 0 }} riscos institucionais mapeados ({{ $doc['secoes']['riscos_estrategicos']['resumo']['criticos_altos'] ?? 0 }} críticos/altos)</td>
                </tr>
              @endif
              <tr>
                <th>Data e Hora de Emissão</th>
                <td>{{ $doc['plano']['gerado_em'] }}</td>
              </tr>
            </tbody>
          </table>
        </td>
      </tr>
      <tr>
        <td class="pre-rodape" data-no-num="1">
          <div>{{ $localUpper }}</div>
          <div>{{ $doc['plano']['ano_emissao'] ?? date('Y') }}</div>
        </td>
      </tr>
    </table>
  </div>

  {{-- SUMÁRIO PAGINADO (NBR 6027 — conta na sequência, sem número impresso; NÃO aplicar page-break-after pois divisória inicia nova @page) --}}
  <div class="sumario" data-no-num="1">
    <h1 class="sumario-titulo" data-no-num="1">SUMÁRIO</h1>
    <table class="sumario-tabela" data-no-num="1">
      <tbody>
        @foreach($doc['estrutura_capitulos'] as $cap)
          <tr class="sumario-cap" data-no-num="1">
            <td class="sumario-tit" data-no-num="1">{{ $cap['codigo'] }} {{ mb_strtoupper($cap['titulo'], 'UTF-8') }}</td>
            <td class="sumario-pag" data-no-num="1">{{ $sumarioPaginas[$cap['id']] ?? '00' }}</td>
          </tr>
          @foreach($cap['subsecoes'] as $sub)
            <tr class="sumario-sub" data-no-num="1">
              <td class="sumario-tit" data-no-num="1">{{ $sub['codigo'] }} {{ $sub['titulo'] }}</td>
              <td class="sumario-pag" data-no-num="1">{{ $sumarioPaginas[$sub['id']] ?? '00' }}</td>
            </tr>
          @endforeach
        @endforeach
      </tbody>
    </table>
  </div>

  {{-- CAPÍTULOS ESTRUTURAIS --}}
  @foreach($doc['estrutura_capitulos'] as $cap)
    @php
      $subsByChave = collect($cap['subsecoes'])->keyBy('chave');
    @endphp

    {{-- Folha Divisória Colorida (único elemento estilizado, página inteira #0F2B4C, numeração suprimida) --}}
    <div class="divisoria" data-divisoria-bg="1" data-toc-id="{{ $cap['id'] }}" data-no-num="1">
      <table class="divisoria-tabela" data-no-num="1">
        <tr>
          <td class="divisoria-topo" data-no-num="1">
            <div class="divisoria-entidade" data-no-num="1">{{ $orgaoUpper }}@if($doc['plano']['entidade_sigla']) ({{ $doc['plano']['entidade_sigla'] }})@endif</div>
            <div class="divisoria-rotulo" data-no-num="1">{{ $cap['rotulo'] }}</div>
            <div class="divisoria-fio" data-no-num="1"></div>
          </td>
        </tr>
        <tr>
          <td class="divisoria-centro" data-no-num="1">
            <h1 class="divisoria-titulo" data-no-num="1">{{ mb_strtoupper($cap['titulo'], 'UTF-8') }}</h1>
            <div class="divisoria-roteiro" data-no-num="1">
              <div class="divisoria-roteiro-label" data-no-num="1">Seções do capítulo</div>
              @foreach($cap['subsecoes'] as $sub)
                <div class="divisoria-roteiro-item" data-no-num="1">{{ $sub['codigo'] }} {{ $sub['titulo'] }}</div>
              @endforeach
            </div>
          </td>
        </tr>
        <tr>
          <td class="divisoria-rodape" data-no-num="1">
            {{ $doc['titulo_documento'] }} — {{ $doc['plano']['nome'] }}
          </td>
        </tr>
      </table>
    </div>

    {{-- Corpo Textual Formal ABNT do Capítulo --}}
    <div class="capitulo-corpo">
      @if($cap['chave'] === 'contextualizacao')
        @php
          $subRef = $subsByChave['referencial'];
          $editoriais = [
            [
              'sub' => $subsByChave['introducao'] ?? null,
              'sec' => $doc['secoes']['introducao'] ?? null,
              'primeira' => true,
              'nota' => 'Texto institucional padrão aplicado (plano sem texto específico cadastrado).',
            ],
            [
              'sub' => $subsByChave['historico'] ?? null,
              'sec' => $doc['secoes']['historico'] ?? null,
              'primeira' => false,
              'nota' => 'Texto institucional padrão aplicado (plano sem histórico específico cadastrado).',
            ],
            [
              'sub' => $subsByChave['infraestrutura'] ?? null,
              'sec' => $doc['secoes']['infraestrutura'] ?? null,
              'primeira' => false,
              'nota' => 'Texto institucional padrão aplicado (plano sem infraestrutura física específica cadastrada).',
            ],
          ];
        @endphp

        @foreach($editoriais as $ed)
          @if($ed['sub'] && $ed['sec'])
            <h2 class="abnt-sec2 {{ $ed['primeira'] ? 'primeira' : '' }}" data-toc-id="{{ $ed['sub']['id'] }}">{{ $ed['sub']['codigo'] }} {{ $ed['sub']['titulo'] }}</h2>
            @if(($ed['sec']['origem'] ?? '') === 'default')
              <div class="nota-padrao">{{ $ed['nota'] }}</div>
            @endif
            @if(!empty($ed['sec']['blocos']))
              @foreach($ed['sec']['blocos'] as $b)
                @if(($b['tipo'] ?? '') === 'subtitulo')
                  <h3 class="abnt-sec3">{{ $b['texto'] ?? '' }}</h3>
                @elseif(($b['tipo'] ?? '') === 'lista')
                  <ul class="abnt-lista">
                    @foreach($b['itens'] ?? [] as $item)
                      <li>{{ $item }}</li>
                    @endforeach
                  </ul>
                @else
                  <p class="abnt">{{ $b['texto'] ?? '' }}</p>
                @endif
              @endforeach
            @else
              @foreach($ed['sec']['paragrafos'] ?? [] as $p)
                <p class="abnt">{{ $p }}</p>
              @endforeach
            @endif
          @endif
        @endforeach

        <h2 class="abnt-sec2" data-toc-id="{{ $subRef['id'] }}">{{ $subRef['codigo'] }} {{ $subRef['titulo'] }}</h2>

        <h3 class="abnt-sec3">{{ $subRef['codigo'] }}.1 Missão</h3>
        <p class="abnt">{{ $doc['secoes']['referencial']['missao'] ?: 'Não informada.' }}</p>

        <h3 class="abnt-sec3">{{ $subRef['codigo'] }}.2 Visão</h3>
        <p class="abnt">{{ $doc['secoes']['referencial']['visao'] ?: 'Não informada.' }}</p>

        <h3 class="abnt-sec3">{{ $subRef['codigo'] }}.3 Valores Institucionais</h3>
        @if(!empty($doc['secoes']['referencial']['valores']))
          <ul class="abnt-lista">
            @foreach($doc['secoes']['referencial']['valores'] as $v)
              <li>{{ $v }}</li>
            @endforeach
          </ul>
        @else
          <p class="abnt">Não informados.</p>
        @endif

        <h3 class="abnt-sec3">{{ $subRef['codigo'] }}.4 Resultados Institucionais</h3>
        @if(!empty($doc['secoes']['referencial']['resultados_institucionais']))
          <ul class="abnt-lista">
            @foreach($doc['secoes']['referencial']['resultados_institucionais'] as $r)
              <li>{{ $r }}</li>
            @endforeach
          </ul>
        @else
          <p class="abnt">Não informados.</p>
        @endif

      @elseif($cap['chave'] === 'diagnostico')
        @php
          $primeiroBloco = true;
          $diagEditoriais = [
            ['sub' => $subsByChave['workshop'] ?? null, 'sec' => $doc['secoes']['diagnostico_workshop'] ?? null],
            ['sub' => $subsByChave['alinhamento'] ?? null, 'sec' => $doc['secoes']['diagnostico_alinhamento'] ?? null],
          ];
        @endphp

        @foreach($diagEditoriais as $ded)
          @if($ded['sub'] && $ded['sec'])
            <h2 class="abnt-sec2 {{ $primeiroBloco ? 'primeira' : '' }}" data-toc-id="{{ $ded['sub']['id'] }}">{{ $ded['sub']['codigo'] }} {{ $ded['sub']['titulo'] }}</h2>
            @php $primeiroBloco = false; @endphp
            @foreach($ded['sec']['blocos'] ?? [] as $b)
              @if(($b['tipo'] ?? '') === 'subtitulo')
                <h3 class="abnt-sec3">{{ $b['texto'] ?? '' }}</h3>
              @elseif(($b['tipo'] ?? '') === 'lista')
                <ul class="abnt-lista">
                  @foreach($b['itens'] ?? [] as $item)
                    <li>{{ $item }}</li>
                  @endforeach
                </ul>
              @else
                <p class="abnt">{{ $b['texto'] ?? '' }}</p>
              @endif
            @endforeach
          @endif
        @endforeach

        @php
          $subDiagRealizados = $subsByChave['diagnosticos_realizados'] ?? null;
          $subDiagIdx = 1;
        @endphp
        @if($subDiagRealizados)
          <h2 class="abnt-sec2 {{ $primeiroBloco ? 'primeira' : '' }}" data-toc-id="{{ $subDiagRealizados['id'] }}">{{ $subDiagRealizados['codigo'] }} {{ $subDiagRealizados['titulo'] }}</h2>
          @php $primeiroBloco = false; @endphp
          <p class="abnt">Tanto o primeiro workshop de apresentação da metodologia quanto as reuniões com chefias foram essenciais para a coleta de fatores ambientais internos e externos. Desses dados, pôde-se construir as análises a seguir:</p>
        @endif

        @if(($subDiagRealizados && !empty($doc['opcoes']['incluir_swot'])) || isset($subsByChave['swot']))
          @php $quadroNum++; @endphp
          @if($subDiagRealizados)
            <h3 class="abnt-sec3">{{ $subDiagRealizados['codigo'] }}.{{ $subDiagIdx++ }} Matriz SWOT / FOFA</h3>
          @else
            @php $subSwot = $subsByChave['swot']; @endphp
            <h2 class="abnt-sec2 {{ $primeiroBloco ? 'primeira' : '' }}" data-toc-id="{{ $subSwot['id'] }}">{{ $subSwot['codigo'] }} {{ $subSwot['titulo'] }}</h2>
            @php $primeiroBloco = false; @endphp
          @endif
          @if($doc['secoes']['analises']['possui_swot'])
            <p class="abnt">A matriz SWOT / FOFA sintetiza os fatores internos (forças e fraquezas) e externos (oportunidades e ameaças), considerados no Workshop de apresentação de metodologia, nas reuniões técnicas e diálogos com chefias, a serem utilizados na formulação estratégica deste ciclo. O quadro a seguir organiza de forma objetiva os achados:</p>
            <div class="legenda-tabela">Quadro {{ $quadroNum }} – Matriz de Análise Ambiental (SWOT / FOFA)</div>
            <table class="abnt-quadro">
              <thead>
                <tr>
                  <th style="width: 50%;">Ambiente Interno</th>
                  <th style="width: 50%;">Ambiente Externo</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td>
                    <strong>{{ $doc['secoes']['analises']['swot']['forcas']['titulo'] }}</strong>
                    <ul class="lista-celula">
                      @forelse($doc['secoes']['analises']['swot']['forcas']['itens'] as $item)
                        <li>{{ $item }}</li>
                      @empty
                        <li>Não informado.</li>
                      @endforelse
                    </ul>
                  </td>
                  <td>
                    <strong>{{ $doc['secoes']['analises']['swot']['oportunidades']['titulo'] }}</strong>
                    <ul class="lista-celula">
                      @forelse($doc['secoes']['analises']['swot']['oportunidades']['itens'] as $item)
                        <li>{{ $item }}</li>
                      @empty
                        <li>Não informado.</li>
                      @endforelse
                    </ul>
                  </td>
                </tr>
                <tr>
                  <td>
                    <strong>{{ $doc['secoes']['analises']['swot']['fraquezas']['titulo'] }}</strong>
                    <ul class="lista-celula">
                      @forelse($doc['secoes']['analises']['swot']['fraquezas']['itens'] as $item)
                        <li>{{ $item }}</li>
                      @empty
                        <li>Não informado.</li>
                      @endforelse
                    </ul>
                  </td>
                  <td>
                    <strong>{{ $doc['secoes']['analises']['swot']['ameacas']['titulo'] }}</strong>
                    <ul class="lista-celula">
                      @forelse($doc['secoes']['analises']['swot']['ameacas']['itens'] as $item)
                        <li>{{ $item }}</li>
                      @empty
                        <li>Não informado.</li>
                      @endforelse
                    </ul>
                  </td>
                </tr>
              </tbody>
            </table>
            <div class="fonte-tabela">{{ $fonteRodape }}</div>
          @else
            <p class="abnt">Matriz SWOT / FOFA não registrada para este planejamento.</p>
          @endif
        @endif

        @if(($subDiagRealizados && !empty($doc['opcoes']['incluir_pestal'])) || isset($subsByChave['pestal']))
          @php $quadroNum++; @endphp
          <div class="bloco-quadro-coeso">
            @if($subDiagRealizados)
              <h3 class="abnt-sec3">{{ $subDiagRealizados['codigo'] }}.{{ $subDiagIdx++ }} Diagnóstico Macroambiental (PESTAL)</h3>
            @else
              @php $subPestal = $subsByChave['pestal']; @endphp
              <h2 class="abnt-sec2 {{ $primeiroBloco ? 'primeira' : '' }}" data-toc-id="{{ $subPestal['id'] }}">{{ $subPestal['codigo'] }} {{ $subPestal['titulo'] }}</h2>
            @endif
            @if($doc['secoes']['analises']['possui_pestal'])
              <p class="abnt">Além da Matriz SWOT, outro diagnóstico importante a ser considerado antes da formulação de estratégias institucionais é o diagnóstico macroambiental (PESTAL), que avalia variáveis políticas, econômicas, sociais, tecnológicas, ambientais e legais com potencial de influência sobre os objetivos institucionais. Das discussões realizadas internamente, foram destacados alguns contextos, conforme o quadro a seguir:</p>
              <div class="legenda-tabela">Quadro {{ $quadroNum }} – Diagnóstico Macroambiental (PESTAL)</div>
              <table class="abnt-quadro">
                <thead>
                  <tr>
                    <th style="width: 24%;">Dimensão</th>
                    <th>Análise Contextual</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach($doc['secoes']['analises']['pestal'] as $dim)
                    <tr>
                      <td><strong>{{ $dim['titulo'] }}</strong></td>
                      <td>
                        @if(!empty($dim['itens']))
                          <ul class="lista-celula">
                            @foreach($dim['itens'] as $item)
                              <li>{{ $item }}</li>
                            @endforeach
                          </ul>
                        @else
                          Não informado.
                        @endif
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
              <div class="fonte-tabela">{{ $fonteRodape }}</div>
            @else
              <p class="abnt">Diagnóstico PESTAL não registrado para este planejamento.</p>
            @endif
          </div>
        @endif

      @elseif($cap['chave'] === 'arquitetura')
        @php
          $subMapa = $subsByChave['mapa'];
          $mapaImgPath = $doc['secoes']['mapa_estrategico_imagem']['path'] ?? null;
          $mapaJpgPath = is_string($mapaImgPath) ? preg_replace('/\.png$/i', '.jpg', $mapaImgPath) : null;
          $mapaImgDataUri = null;
          if (is_string($mapaJpgPath) && is_file($mapaJpgPath)) {
            $mapaImgDataUri = 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($mapaJpgPath));
          } elseif (is_string($mapaImgPath) && is_file($mapaImgPath)) {
            $mapaImgDataUri = 'data:image/png;base64,' . base64_encode((string) file_get_contents($mapaImgPath));
          }
          $siglaOrg = !empty($doc['plano']['entidade_sigla']) ? ' pela ' . $doc['plano']['entidade_sigla'] : '';
        @endphp
        <h2 class="abnt-sec2 primeira" data-toc-id="{{ $subMapa['id'] }}">{{ $subMapa['codigo'] }} {{ $subMapa['titulo'] }}</h2>
        <p class="abnt">A arquitetura estratégica desenhada{{ $siglaOrg }} organiza-se em {{ $doc['totais']['eixos'] }} eixos temáticos, compreendendo {{ $doc['totais']['objetivos'] }} objetivos estratégicos e {{ $doc['totais']['krs'] }} resultados-chave (KRs), articulados de forma integrada às entregas das unidades.</p>

        @if($mapaImgDataUri)
          <div class="mapa-visual-box">
            <img src="{{ $mapaImgDataUri }}" alt="{{ $doc['secoes']['mapa_estrategico_imagem']['alt'] ?? 'Mapa Estratégico Institucional' }}">
          </div>
        @endif

        @forelse($doc['secoes']['mapa_estrategico'] as $idxEixo => $eixo)
          <div class="eixo-bloco-abnt">
            <h3 class="abnt-sec3">{{ $subMapa['codigo'] }}.{{ $idxEixo + 1 }} {{ $eixo['nome'] }}</h3>
            <p class="nota-padrao">Composição: {{ $eixo['qtd_objetivos'] }} {{ (int) $eixo['qtd_objetivos'] === 1 ? 'objetivo estratégico' : 'objetivos estratégicos' }}, {{ $eixo['qtd_krs'] }} {{ (int) $eixo['qtd_krs'] === 1 ? 'resultado-chave (KR)' : 'resultados-chave (KRs)' }} e {{ $eixo['qtd_entregas'] }} {{ (int) $eixo['qtd_entregas'] === 1 ? 'entrega vinculada' : 'entregas vinculadas' }}.</p>
            <ul class="abnt-lista">
              @foreach($eixo['objetivos'] as $obj)
                <li>{{ $obj['nome'] }}</li>
              @endforeach
            </ul>
          </div>
        @empty
          <p class="abnt">Nenhum eixo ou objetivo cadastrado neste planejamento.</p>
        @endforelse

        @if(isset($subsByChave['objetivos']))
          @php
            $subObj = $subsByChave['objetivos'];
            $orgLabel = $doc['plano']['entidade_sigla'] ?: $doc['plano']['entidade_nome'];
          @endphp
          <h2 class="abnt-sec2" data-toc-id="{{ $subObj['id'] }}">{{ $subObj['codigo'] }} {{ $subObj['titulo'] }}</h2>
          <p class="abnt">Os objetivos estratégicos definidos pela direção da {{ $orgLabel }} para o ciclo de 2027-2030 foram segmentados em metas pactuadas com as unidades responsáveis pela execução ou apoio e foram discriminadas da seguinte forma:</p>
          @forelse($doc['secoes']['plano_objetivos_metas'] as $eixo)
            @php $tabelaNum++; @endphp
            <div class="legenda-tabela">Tabela {{ $tabelaNum }} – Objetivos Estratégicos e Metas (KRs): {{ $eixo['nome'] }}</div>
            <table class="abnt-tabela">
              <thead>
                <tr>
                  <th>Objetivo Estratégico / Meta (KR)</th>
                  <th style="width: 14%;" class="num">Entregas</th>
                  <th style="width: 14%;" class="num">Unidades</th>
                </tr>
              </thead>
              <tbody>
                @foreach($eixo['objetivos'] as $obj)
                  <tr>
                    <td>
                      <strong>{{ $obj['nome'] }}</strong>
                      @if(!empty($obj['fundamentacao']))
                        <div class="detalhe-tabela">{{ $obj['fundamentacao'] }}</div>
                      @endif
                    </td>
                    <td class="num"><strong>{{ $obj['qtd_entregas'] }}</strong></td>
                    <td class="num">{{ $obj['qtd_unidades'] }}</td>
                  </tr>
                  @foreach($obj['krs'] as $kr)
                    <tr>
                      <td>
                        <div class="kr-linha">{{ $kr['nome'] }}</div>
                        @if(!empty($kr['fundamentacao']))
                          <div class="detalhe-tabela" style="padding-left: 5mm;">{{ $kr['fundamentacao'] }}</div>
                        @endif
                      </td>
                      <td class="num">{{ $kr['qtd_entregas'] }}</td>
                      <td class="num">{{ $kr['qtd_unidades'] }}</td>
                    </tr>
                  @endforeach
                @endforeach
              </tbody>
            </table>
            <div class="fonte-tabela">{{ $fonteRodape }}</div>
          @empty
            <p class="abnt">Sem objetivos e metas registrados.</p>
          @endforelse
        @endif

      @elseif($cap['chave'] === 'desdobramento')
        @php $primeiroBloco = true; @endphp

        @if(isset($subsByChave['planos']))
          @php
            $subPlanos = $subsByChave['planos'];
            $resPlanos = $doc['secoes']['sintese_planos_acao']['resumo'];
            $primeiroBloco = false;
            $tabelaNum++;
          @endphp
          <h2 class="abnt-sec2 primeira" data-toc-id="{{ $subPlanos['id'] }}">{{ $subPlanos['codigo'] }} {{ $subPlanos['titulo'] }}</h2>
          <p class="abnt">O desdobramento tático-operacional do ciclo contempla {{ $resPlanos['total_planos'] }} planos de ação setoriais distribuídos em {{ $resPlanos['total_unidades'] }} unidades administrativas e finalísticas, totalizando {{ $resPlanos['total_entregas'] }} entregas vinculadas às metas estratégicas institucionais. Esses planos de ação foram alinhados diretamente com os chefes das unidades em reuniões bilaterais e/ou por manifestações por escrito em processos administrativos e servem como cadernos de iniciativas orientadoras de ações e projetos aos gestores, com o propósito de auxiliar no atingimento das metas propostas pela instituição. Eles foram compilados conforme tabela a seguir:</p>

          @if(!empty($doc['secoes']['sintese_planos_acao']['planos']))
            <div class="legenda-tabela">Tabela {{ $tabelaNum }} – Síntese dos Planos de Ação Setoriais por Unidade</div>
            <table class="abnt-tabela">
              <thead>
                <tr>
                  <th style="width: 12%;">Unidade</th>
                  <th>Plano de Ação Setorial</th>
                  <th style="width: 24%;">Gestor Responsável</th>
                  <th style="width: 18%;">Vigência</th>
                  <th style="width: 10%;" class="num">Entregas</th>
                </tr>
              </thead>
              <tbody>
                @foreach($doc['secoes']['sintese_planos_acao']['planos'] as $pl)
                  <tr>
                    <td class="center"><strong>{{ $pl['unidade_sigla'] }}</strong></td>
                    <td>{{ $pl['nome'] }}</td>
                    <td class="center">{{ $pl['gestor'] }}</td>
                    <td class="center" style="white-space: nowrap;">{{ $pl['data_inicio'] }} a {{ $pl['data_fim'] }}</td>
                    <td class="num">{{ $pl['qtd_entregas'] }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
            <div class="fonte-tabela">{{ $fonteRodape }}</div>
          @else
            <p class="abnt">Nenhum plano de ação setorial vinculado a este planejamento até o momento.</p>
          @endif
        @endif

        @if(isset($subsByChave['projetos']))
          @php
            $subProj = $subsByChave['projetos'];
            $resProj = $doc['secoes']['projetos_estruturantes']['resumo'];
            $quadroNum++;
          @endphp
          <h2 class="abnt-sec2 {{ $primeiroBloco ? 'primeira' : '' }}" data-toc-id="{{ $subProj['id'] }}">{{ $subProj['codigo'] }} {{ $subProj['titulo'] }}</h2>
          <p class="abnt">Estão vinculados ao planejamento {{ $resProj['total_projetos'] }} propostas de projetos estruturantes e grupos transversais estratégicos, que reúnem marcos e entregáveis programados para execução coordenada entre unidades.</p>

          @if(!empty($doc['secoes']['projetos_estruturantes']['projetos']))
            <div class="legenda-tabela">Quadro {{ $quadroNum }} – Portfólio de Projetos Estruturantes e Grupos Transversais</div>
            <table class="abnt-quadro">
              <thead>
                <tr>
                  <th style="width: 11%;">Código</th>
                  <th>Projeto / Objetivo</th>
                  <th style="width: 24%;">Líder e Unidades Envolvidas</th>
                  <th style="width: 22%;">KRs Vinculados / Horizonte</th>
                </tr>
              </thead>
              <tbody>
                @foreach($doc['secoes']['projetos_estruturantes']['projetos'] as $pr)
                  <tr>
                    <td class="center"><strong>{{ $pr['codigo'] }}</strong></td>
                    <td>
                      <strong>{{ $pr['titulo'] }}</strong>
                      <div class="detalhe-tabela">{{ $pr['tipo'] }}</div>
                      @if(!empty($pr['objetivo']))
                        <div class="detalhe-tabela">{{ $pr['objetivo'] }}</div>
                      @endif
                    </td>
                    <td class="center">
                      <strong>Líder:</strong> {{ $pr['lider'] }}
                      <div class="detalhe-tabela"><strong>Participantes:</strong> {{ $pr['unidades_participantes'] }}</div>
                    </td>
                    <td class="center">
                      <div>{{ $pr['krs_vinculados'] }}</div>
                      <div class="detalhe-tabela">{{ $pr['prazo'] }}</div>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
            <div class="fonte-tabela">{{ $fonteRodape }}</div>
          @else
            <p class="abnt">Nenhum projeto estruturante vinculado a este planejamento.</p>
          @endif
        @endif

      @elseif($cap['chave'] === 'riscos')
        @php
          $subPan = $subsByChave['riscos_panorama'];
          $subMat = $subsByChave['riscos_matriz'];
          $riscosSec = $doc['secoes']['riscos_estrategicos'];
          $resRisco = $riscosSec['resumo'];
          $mitStr = $resRisco['mitigacao_media_pct'] !== null
            ? number_format((float) $resRisco['mitigacao_media_pct'], 1, ',', '.') . '%'
            : 'Sem ações vinculadas';
          $tabelaNum++;
        @endphp

        <h2 class="abnt-sec2 primeira" data-toc-id="{{ $subPan['id'] }}">{{ $subPan['codigo'] }} {{ $subPan['titulo'] }}</h2>
        <p class="abnt">A matriz institucional de riscos acompanha {{ $resRisco['total_riscos'] }} riscos estratégicos ativos vinculados ao ciclo, dos quais {{ $resRisco['criticos_altos'] }} apresentam severidade crítica ou alta e {{ $resRisco['atuacao_maxima'] }} demandam atuação máxima de governança.</p>

        <div class="legenda-tabela">Tabela {{ $tabelaNum }} – Indicadores Consolidados da Gestão de Riscos Estratégicos</div>
        <table class="abnt-tabela">
          <thead>
            <tr>
              <th>Indicador</th>
              <th style="width: 30%;" class="num">Valor Apurado</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>Riscos estratégicos ativos monitorados</td>
              <td class="num">{{ $resRisco['total_riscos'] }}</td>
            </tr>
            <tr>
              <td>Riscos classificados em nível crítico ou alto</td>
              <td class="num">{{ $resRisco['criticos_altos'] }}</td>
            </tr>
            <tr>
              <td>Riscos em atuação máxima de governança</td>
              <td class="num">{{ $resRisco['atuacao_maxima'] }}</td>
            </tr>
            <tr>
              <td>Riscos cobertos por ações mitigadoras vinculadas</td>
              <td class="center">{{ $resRisco['riscos_com_acoes'] ?? 0 }} / {{ $resRisco['total_riscos'] }} ({{ $resRisco['mitigacao_integral'] ?? 0 }} integrais · {{ $resRisco['mitigacao_parcial'] ?? 0 }} parciais)</td>
            </tr>
            <tr>
              <td>Mitigação média real apurada (execução)</td>
              <td class="num">{{ $mitStr }}</td>
            </tr>
            <tr>
              <td>Contingências em alerta ou acionadas</td>
              <td class="num">{{ $resRisco['contingencias_alerta'] }}</td>
            </tr>
          </tbody>
        </table>
        <div class="fonte-tabela">{{ $fonteRodape }}</div>

        <h2 class="abnt-sec2" data-toc-id="{{ $subMat['id'] }}">{{ $subMat['codigo'] }} {{ $subMat['titulo'] }}</h2>
        @if(!empty($riscosSec['riscos']))
          @php $quadroNum++; @endphp
          <div class="legenda-tabela">Quadro {{ $quadroNum }} – Matriz de Riscos Estratégicos, Classificação e Mitigação</div>
          <table class="abnt-quadro">
            <thead>
              <tr>
                <th style="width: 9%;">Código</th>
                <th>Risco / Evento e KRs Expostos</th>
                <th style="width: 19%;">Classificação</th>
                <th style="width: 15%;">Responsáveis / Status</th>
                <th style="width: 16%;">Mitigação</th>
              </tr>
            </thead>
            <tbody>
              @foreach($riscosSec['riscos'] as $rk)
                <tr>
                  <td class="center"><strong>{{ $rk['codigo'] }}</strong></td>
                  <td>
                    <strong>{{ $rk['titulo'] }}</strong>
                    <div class="detalhe-tabela">{{ $rk['descricao_evento'] }}</div>
                    @if($rk['krs_vinculados'] !== '—')
                      <div class="detalhe-tabela"><strong>KRs/Objetivos:</strong> {{ $rk['krs_vinculados'] }}</div>
                    @endif
                  </td>
                  <td class="center">
                    <div><strong>{{ $rk['nivel_inerente'] }}</strong> (Res.: {{ $rk['nivel_residual'] }})</div>
                    <div class="detalhe-tabela">Rel.: {{ $rk['relevancia'] }} · At.: {{ $rk['atuacao'] }}</div>
                  </td>
                  <td class="center">
                    <div>{{ $rk['responsaveis'] }}</div>
                    <div class="detalhe-tabela">{{ $rk['status'] }}</div>
                  </td>
                  <td class="center">
                    @if(!empty($rk['grau_mitigacao']))
                      <div><strong>{{ $rk['grau_mitigacao'] }}</strong></div>
                      <div class="detalhe-tabela">
                        {{ $rk['qtd_acoes'] }} ação(ões) · {{ $rk['indice_mitigacao_pct'] !== null ? number_format((float) $rk['indice_mitigacao_pct'], 1, ',', '.') . '% exec.' : '—' }}
                      </div>
                    @else
                      <div>{{ $rk['indice_mitigacao_pct'] !== null ? number_format((float) $rk['indice_mitigacao_pct'], 1, ',', '.') . '%' : '—' }}</div>
                      <div class="detalhe-tabela">{{ $rk['qtd_acoes'] }} ação(ões)</div>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
          <div class="fonte-tabela">{{ $fonteRodape }}</div>
        @else
          <p class="abnt">Nenhum risco estratégico mapeado para este ciclo.</p>
        @endif
      @endif
    </div>
  @endforeach
</body>
</html>
