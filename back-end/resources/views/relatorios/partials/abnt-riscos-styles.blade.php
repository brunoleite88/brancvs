@php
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
    font-size: 11.5pt;
    font-weight: bold;
    color: #0f2b4c;
    margin: 12pt 0 5pt 0;
    line-height: 1.3;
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
    font-size: 11pt;
    line-height: 1.4;
    text-indent: 0;
    text-align: justify;
    margin: 0 0 5pt 0;
  }

  .nota-padrao {
    font-size: 10pt;
    line-height: 1.25;
    color: #444444;
    font-style: italic;
    margin: 0 0 8pt 0;
  }

  ul.abnt-lista {
    margin: 2pt 0 6pt 6mm;
    padding: 0 0 0 5mm;
    font-size: 10.5pt;
    line-height: 1.35;
  }

  ul.abnt-lista li {
    margin-bottom: 2.5pt;
    text-align: justify;
  }

  .bloco-coeso {
    page-break-inside: avoid;
    margin-bottom: 10pt;
  }

  .ficha-risco {
    border: 0.75pt solid #444444;
    border-left: 3pt solid #0f2b4c;
    padding: 8pt 10pt;
    margin-bottom: 12pt;
    page-break-inside: avoid;
  }

  .ficha-risco-titulo {
    font-size: 11pt;
    font-weight: bold;
    color: #111111;
    margin: 0 0 5pt 0;
  }

  .ficha-sub-label {
    font-size: 9pt;
    font-weight: bold;
    color: #0f2b4c;
    text-transform: uppercase;
    margin: 6pt 0 2pt 0;
    page-break-after: avoid;
  }

  .alerta-box {
    background: #fff7ed;
    border: 0.75pt solid #c2410c;
    padding: 4pt 7pt;
    margin: 4pt 0 6pt 0;
    font-size: 9.5pt;
    color: #9a3412;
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
    font-size: 9.5pt;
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
    font-size: 9.5pt;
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

  table.abnt-quadro td.num,
  table.abnt-quadro td.center,
  table.abnt-tabela td.num,
  table.abnt-tabela td.center,
  .num,
  .center {
    text-align: center;
  }

  table.abnt-quadro td.num,
  table.abnt-tabela td.num,
  .num {
    white-space: nowrap;
  }

  /* Matriz heatmap ABNT */
  table.abnt-matriz {
    width: 100%;
    border-collapse: collapse;
    margin: 0;
  }

  table.abnt-matriz th,
  table.abnt-matriz td {
    border: 0.75pt solid #333333;
    padding: 5pt 4pt;
    font-size: 9pt;
    line-height: 1.15;
    vertical-align: middle;
  }

  table.abnt-matriz th {
    background-color: #efefef;
    font-weight: bold;
    color: #111111;
  }

  table.abnt-matriz td {
    text-align: center;
  }

  .hm-num {
    font-size: 11.5pt;
    font-weight: bold;
    display: block;
  }

  .hm-sub {
    font-size: 7.5pt;
    font-weight: bold;
    text-transform: uppercase;
    display: block;
    margin-top: 1pt;
  }

  .detalhe-tabela {
    font-size: 8.5pt;
    line-height: 1.2;
    color: #333333;
    margin-top: 2pt;
  }

  .st-acionado { color: #991b1b; font-weight: bold; }
  .st-alerta { color: #9a3412; font-weight: bold; }
</style>
