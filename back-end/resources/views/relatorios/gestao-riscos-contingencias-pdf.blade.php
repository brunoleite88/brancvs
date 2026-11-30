@php
  $escopo = $painel['escopo_documento'] ?? [];
  $orgaoHeader = $escopo['cabecalho_orgao'] ?? ($escopo['entidade_nome'] ?? 'Instituição');
  $unidadeEscopo = $escopo['unidade'] ?? null;
  $plEscopo = $escopo['planejamento'] ?? null;
  $tituloPlano = $unidadeEscopo
      ? "Plano de Contingências — {$unidadeEscopo['sigla']}"
      : 'Plano Institucional de Contingências';
  $pc = $painel['plano_contingencias'] ?? [
      'resumo' => ['total_contingencias' => 0, 'riscos_cobertos' => 0, 'riscos_sem_contingencia' => 0, 'prontas' => 0, 'em_alerta' => 0, 'acionadas' => 0, 'executadas' => 0, 'incidentes_registrados' => 0, 'desvios_entrega_ativos' => 0],
      'matriz_acionamento' => [],
      'riscos_sem_contingencia' => [],
      'historico_incidentes' => [],
  ];
  $resPc = $pc['resumo'];
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <title>{{ $tituloPlano }}</title>
  <style>
    @page {
      margin: 20mm 15mm 18mm 15mm;
      @top-left {
        content: "{{ $orgaoHeader }}";
        font-family: "DejaVu Sans", sans-serif;
        font-size: 8pt;
        color: #64748b;
      }
      @top-right {
        content: "{{ $tituloPlano }}";
        font-family: "DejaVu Sans", sans-serif;
        font-size: 8pt;
        color: #64748b;
      }
      @bottom-left {
        content: "Emitido em {{ $painel['gerado_em'] }}";
        font-family: "DejaVu Sans", sans-serif;
        font-size: 8pt;
        color: #64748b;
      }
      @bottom-right {
        content: "Página " counter(page) " de " counter(pages);
        font-family: "DejaVu Sans", sans-serif;
        font-size: 8pt;
        color: #64748b;
      }
    }
    body {
      font-family: "DejaVu Sans", sans-serif;
      font-size: 9pt;
      line-height: 1.42;
      color: #1f2937;
      margin: 0;
    }
    .doc-header {
      border-top: 3px solid #b91c1c;
      border-bottom: 1px solid #cbd5e1;
      padding: 10px 0 12px 0;
      margin-bottom: 12px;
    }
    .orgao {
      font-size: 8.5pt;
      font-weight: bold;
      color: #475569;
      text-transform: uppercase;
      letter-spacing: 0.05em;
    }
    h1 {
      font-size: 16pt;
      color: #0f172a;
      margin: 4px 0 2px 0;
    }
    h2 {
      font-size: 11.2pt;
      color: #0f172a;
      border-bottom: 1.5px solid #b91c1c;
      padding-bottom: 4px;
      margin: 14px 0 8px 0;
    }
    table {
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 11px;
    }
    th, td {
      border: 1px solid #cbd5e1;
      padding: 5px 7px;
      font-size: 8.1pt;
      text-align: left;
      vertical-align: top;
    }
    th {
      background-color: #f8fafc;
      color: #334155;
      font-weight: bold;
    }
    .num { text-align: right; }
    .kpi-grid td {
      width: 33.3%;
      background: #f8fafc;
      text-align: center;
      padding: 7px;
    }
    .kpi-label {
      font-size: 7.4pt;
      color: #475569;
      text-transform: uppercase;
    }
    .kpi-val {
      font-size: 13.5pt;
      font-weight: bold;
      color: #0f172a;
      margin-top: 2px;
    }
    .st-acionado { color: #991b1b; font-weight: bold; }
    .st-alerta { color: #9a3412; font-weight: bold; }
    .muted { color: #64748b; }
  </style>
</head>
<body>
  <div class="doc-header">
    <div class="orgao">{{ $escopo['entidade_nome'] ?? 'Instituição' }}</div>
    <h1>{{ $tituloPlano }}</h1>
    <div class="muted">
      Escopo Operacional: <strong>{{ $escopo['abrangencia_label'] ?? 'Institucional' }}</strong>
      @if($plEscopo) · Ciclo: {{ $plEscopo['nome'] }} ({{ $plEscopo['periodo'] }})@endif
    </div>
  </div>

  <table>
    <tbody>
      <tr>
        <th style="width: 24%">Abrangência</th>
        <td>{{ $escopo['abrangencia_label'] ?? 'Institucional' }}</td>
        <th style="width: 18%">Emissão</th>
        <td style="width: 22%">{{ $painel['gerado_em'] }}</td>
      </tr>
      @if($unidadeEscopo)
        <tr>
          <th>Unidade Focal</th>
          <td>{{ $unidadeEscopo['sigla'] }} — {{ $unidadeEscopo['nome'] }}</td>
          <th>Gestor Titular</th>
          <td>{{ $unidadeEscopo['gestor'] ?: 'Não designado' }}</td>
        </tr>
      @endif
      @if(!empty($escopo['filtros_aplicados']))
        <tr>
          <th>Filtros Aplicados</th>
          <td colspan="3">{{ implode(' | ', $escopo['filtros_aplicados']) }}</td>
        </tr>
      @endif
    </tbody>
  </table>

  <table class="kpi-grid">
    <tr>
      <td>
        <div class="kpi-label">Planos de Contingência</div>
        <div class="kpi-val">{{ $resPc['total_contingencias'] }}</div>
      </td>
      <td>
        <div class="kpi-label">Prontas / Em Alerta</div>
        <div class="kpi-val">{{ $resPc['prontas'] }} / {{ $resPc['em_alerta'] }}</div>
      </td>
      <td>
        <div class="kpi-label">Acionadas / Executadas</div>
        <div class="kpi-val">{{ $resPc['acionadas'] }} / {{ $resPc['executadas'] }}</div>
      </td>
    </tr>
    <tr>
      <td>
        <div class="kpi-label">Riscos Cobertos</div>
        <div class="kpi-val">{{ $resPc['riscos_cobertos'] }}</div>
      </td>
      <td>
        <div class="kpi-label">Sem Contingência (Lacunas)</div>
        <div class="kpi-val">{{ $resPc['riscos_sem_contingencia'] }}</div>
      </td>
      <td>
        <div class="kpi-label">Incidentes / Desvios Ativos</div>
        <div class="kpi-val">{{ $resPc['incidentes_registrados'] }} / {{ $resPc['desvios_entrega_ativos'] }}</div>
      </td>
    </tr>
  </table>

  <h2>1. Matriz Operacional de Acionamento Rápido</h2>
  @if(!empty($pc['matriz_acionamento']))
    <table>
      <thead>
        <tr>
          <th style="width: 16%">Risco / Nível</th>
          <th style="width: 24%">Gatilho Objetivo de Disparo</th>
          <th style="width: 28%">Ação Contingencial (Plano B)</th>
          <th style="width: 17%">Executor &amp; Gestor</th>
          <th style="width: 15%">Status / Desvios</th>
        </tr>
      </thead>
      <tbody>
        @foreach($pc['matriz_acionamento'] as $item)
          <tr>
            <td>
              <strong>{{ $item['risco_codigo'] }}</strong> ({{ $item['risco_nivel'] }})<br>
              {{ $item['risco_titulo'] }}<br>
              <span class="muted"><strong>Plano:</strong> {{ $item['contingencia_titulo'] }}</span>
            </td>
            <td>{{ $item['gatilho'] }}</td>
            <td>{{ $item['acao_contingencial'] }}</td>
            <td>
              <strong>{{ $item['unidade_sigla'] }}</strong><br>
              <span class="muted">Gestor: {{ $item['gestor_executor'] }}</span>
            </td>
            <td>
              <span class="{{ $item['status'] === 'ACIONADO' ? 'st-acionado' : ($item['status'] === 'EM_ALERTA' ? 'st-alerta' : '') }}">
                {{ $item['status_label'] }}
              </span>
              @if($item['acionado_em'])
                <br><span class="muted">Em {{ $item['acionado_em'] }}</span>
              @endif
              @if(!empty($item['observacao_acionamento']))
                <br><span class="muted">{{ $item['observacao_acionamento'] }}</span>
              @endif
              @if(!empty($item['desvios_entrega']))
                <br><strong>Desvios ligados:</strong>
                @foreach($item['desvios_entrega'] as $dv)
                  <div>• {{ $dv }}</div>
                @endforeach
              @endif
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @else
    <p class="muted">Nenhum plano de contingência cadastrado para os riscos do escopo selecionado.</p>
  @endif

  @if(!empty($pc['riscos_sem_contingencia']))
    <h2>2. Lacunas de Cobertura (Riscos Ativos sem Contingência Definida)</h2>
    <table>
      <thead>
        <tr>
          <th style="width: 9%">Código</th>
          <th>Risco Institucional</th>
          <th style="width: 14%">Nível / Atuação</th>
          <th style="width: 18%">Responsáveis</th>
          <th class="num" style="width: 13%">Desvios</th>
        </tr>
      </thead>
      <tbody>
        @foreach($pc['riscos_sem_contingencia'] as $lac)
          <tr>
            <td><strong>{{ $lac['codigo'] }}</strong></td>
            <td>{{ $lac['titulo'] }}</td>
            <td>{{ $lac['nivel_inerente'] }} / {{ $lac['atuacao'] }}</td>
            <td>{{ $lac['responsaveis'] }}</td>
            <td class="num">{{ $lac['desvios_ativos'] }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif

  <h2>{{ !empty($pc['riscos_sem_contingencia']) ? '3' : '2' }}. Registro de Incidentes, Repactuações e Acionamentos</h2>
  @if(!empty($pc['historico_incidentes']))
    <table>
      <thead>
        <tr>
          <th style="width: 11%">Data</th>
          <th style="width: 12%">Origem</th>
          <th style="width: 14%">Risco / Plano</th>
          <th>Descrição da Ocorrência</th>
          <th style="width: 24%">Impacto Observado</th>
        </tr>
      </thead>
      <tbody>
        @foreach($pc['historico_incidentes'] as $inc)
          <tr>
            <td>{{ $inc['data_ocorrencia'] }}</td>
            <td>{{ $inc['origem'] }}</td>
            <td>
              <strong>{{ $inc['risco_codigo'] }}</strong>
              @if($inc['contingencia_titulo'] !== '-')
                <br><span class="muted">{{ $inc['contingencia_titulo'] }}</span>
              @endif
            </td>
            <td>
              {{ $inc['descricao'] }}
              @if($inc['registrado_por'] !== '-')
                <br><span class="muted">Por: {{ $inc['registrado_por'] }}</span>
              @endif
            </td>
            <td>{{ $inc['impacto_real'] }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @else
    <p class="muted">Nenhum incidente ou acionamento registrado no banco para os riscos deste escopo.</p>
  @endif
</body>
</html>
