@php
  $escopo = $painel['escopo_documento'] ?? [];
  $orgaoHeader = $escopo['cabecalho_orgao'] ?? ($escopo['entidade_nome'] ?? 'Instituição');
  $unidadeEscopo = $escopo['unidade'] ?? null;
  $plEscopo = $escopo['planejamento'] ?? null;
  $tituloPlano = $unidadeEscopo
      ? "Plano de Gestão de Riscos — {$unidadeEscopo['sigla']}"
      : 'Plano de Gestão de Riscos Institucionais';
  $governanca = $painel['governanca_unidades'] ?? [];
  $cronograma = $painel['cronograma_tratamento'] ?? ['acoes_tratamento' => [], 'agenda_revisoes' => []];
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
      border-top: 3px solid #1351b4;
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
      border-bottom: 1.5px solid #1351b4;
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
    .center { text-align: center; }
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
    .risco-bloco {
      border: 1px solid #cbd5e1;
      border-left: 3px solid #1351b4;
      padding: 9px 11px;
      margin-bottom: 12px;
      page-break-inside: avoid;
    }
    .risco-titulo {
      font-size: 10.2pt;
      font-weight: bold;
      color: #0f172a;
      margin: 0 0 5px 0;
    }
    .sub-label {
      font-size: 7.8pt;
      font-weight: bold;
      color: #1351b4;
      text-transform: uppercase;
      margin: 6px 0 2px 0;
    }
    .alerta-box {
      background: #fff7ed;
      border: 1px solid #fdba74;
      padding: 5px 7px;
      margin: 5px 0;
      font-size: 8pt;
      color: #9a3412;
    }
    ul { margin: 2px 0 4px 16px; padding: 0; }
    li { margin-bottom: 2px; }
    .muted { color: #64748b; }
    .badge {
      display: inline-block;
      padding: 1px 5px;
      border-radius: 3px;
      font-size: 7.4pt;
      font-weight: bold;
      border: 1px solid #cbd5e1;
      background: #f1f5f9;
      color: #1e293b;
    }
  </style>
</head>
<body>
  <div class="doc-header">
    <div class="orgao">{{ $escopo['entidade_nome'] ?? 'Instituição' }}</div>
    <h1>{{ $tituloPlano }}</h1>
    <div class="muted">
      Escopo: <strong>{{ $escopo['abrangencia_label'] ?? 'Institucional' }}</strong>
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
      @if($plEscopo && (!empty($plEscopo['missao']) || !empty($plEscopo['visao'])))
        <tr>
          <th>Referencial do Ciclo</th>
          <td colspan="3">
            @if(!empty($plEscopo['missao']))<strong>Missão:</strong> {{ $plEscopo['missao'] }}<br>@endif
            @if(!empty($plEscopo['visao']))<strong>Visão:</strong> {{ $plEscopo['visao'] }}@endif
          </td>
        </tr>
      @endif
      @if(!empty($escopo['filtros_aplicados']))
        <tr>
          <th>Filtros do Escopo</th>
          <td colspan="3">{{ implode(' | ', $escopo['filtros_aplicados']) }}</td>
        </tr>
      @endif
    </tbody>
  </table>

  <table class="kpi-grid">
    <tr>
      <td>
        <div class="kpi-label">Riscos Mapeados</div>
        <div class="kpi-val">{{ $painel['resumo']['total_riscos'] }}</div>
      </td>
      <td>
        <div class="kpi-label">Críticos / Altos</div>
        <div class="kpi-val">{{ $painel['resumo']['criticos_altos'] }}</div>
      </td>
      <td>
        <div class="kpi-label">Atuação Máxima</div>
        <div class="kpi-val">{{ $painel['resumo']['atuacao_maxima'] }}</div>
      </td>
    </tr>
    <tr>
      <td>
        <div class="kpi-label">Contingências Alerta/Acion.</div>
        <div class="kpi-val">{{ $painel['resumo']['contingencias_alerta_acionadas'] }}</div>
      </td>
      <td>
        <div class="kpi-label">KRs Expostos / Vínculos</div>
        <div class="kpi-val" style="font-size: 10.5pt">{{ $painel['resumo']['krs_expostos'] }} KRs · {{ $painel['resumo']['entregas_vinculadas'] }} ent. · {{ $painel['resumo']['projetos_vinculados'] }} proj.</div>
      </td>
      <td>
        <div class="kpi-label">Mitigação Média Real</div>
        <div class="kpi-val">{{ $painel['resumo']['indice_mitigacao_medio'] !== null ? number_format((float) $painel['resumo']['indice_mitigacao_medio'], 1, ',', '.') . '%' : 'Sem ações' }}</div>
      </td>
    </tr>
  </table>

  <h2>1. Governança e Responsabilidades por Unidade</h2>
  @if(!empty($governanca))
    <table>
      <thead>
        <tr>
          <th style="width: 11%">Sigla</th>
          <th style="width: 24%">Unidade Organizacional</th>
          <th style="width: 21%">Gestor Titular</th>
          <th style="width: 24%">Papéis na Gestão de Riscos</th>
          <th class="num" style="width: 20%">Carteira Vinculada</th>
        </tr>
      </thead>
      <tbody>
        @foreach($governanca as $g)
          <tr>
            <td><strong>{{ $g['sigla'] }}</strong></td>
            <td>{{ $g['nome'] }}</td>
            <td>{{ $g['gestor'] }}</td>
            <td>{{ $g['papeis'] }}</td>
            <td class="num">
              {{ $g['riscos_gestora'] }} gest. · {{ $g['entregas_qtd'] }} ent. · {{ $g['contingencias_qtd'] }} cont.
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @else
    <p class="muted">Nenhuma unidade vinculada aos riscos no escopo selecionado.</p>
  @endif

  <h2>2. Parâmetros de Classificação e Matriz de Priorização</h2>
  <table>
    <thead>
      <tr>
        <th style="width: 50%">Relevância (Impacto na Missão)</th>
        <th style="width: 50%">Necessidade de Atuação (Urgência)</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td>
          <ul>
            @foreach($catalogos['relevancias'] as $rel)
              <li><strong>{{ $rel['label'] }}:</strong> {{ $rel['descricao'] }}</li>
            @endforeach
          </ul>
        </td>
        <td>
          <ul>
            @foreach($catalogos['atuacoes'] as $at)
              <li><strong>{{ $at['label'] }}:</strong> {{ $at['descricao'] }}</li>
            @endforeach
          </ul>
        </td>
      </tr>
    </tbody>
  </table>

  <table>
    <thead>
      <tr>
        <th style="width: 24%">Relevância \ Atuação</th>
        @foreach($painel['matriz']['colunas'] as $col)
          <th class="center">{{ $col['label'] }}</th>
        @endforeach
      </tr>
    </thead>
    <tbody>
      @foreach($painel['matriz']['linhas'] as $linha)
        <tr>
          <th>{{ $linha['relevancia_label'] }}</th>
          @foreach($linha['celulas'] as $cel)
            <td class="center">
              <strong>{{ $cel['total'] }}</strong><br>
              <span class="muted">{{ $cel['nivel'] }}</span>
            </td>
          @endforeach
        </tr>
      @endforeach
    </tbody>
  </table>

  <h2>3. Exposição Estratégica e Inventário de Riscos</h2>
  @if(!empty($painel['exposicao_por_eixo']))
    <table>
      <thead>
        <tr>
          <th>Eixo Temático</th>
          <th class="num" style="width: 11%">Riscos</th>
          <th class="num" style="width: 14%">Críticos/Altos</th>
          <th class="num" style="width: 13%">KRs Expostos</th>
          <th class="num" style="width: 14%">Ações Setoriais</th>
          <th class="num" style="width: 14%">Mitigação Real</th>
        </tr>
      </thead>
      <tbody>
        @foreach($painel['exposicao_por_eixo'] as $ex)
          <tr>
            <td><strong>{{ $ex['nome'] }}</strong></td>
            <td class="num">{{ $ex['total_riscos'] }}</td>
            <td class="num">{{ $ex['criticos_altos'] }}</td>
            <td class="num">{{ $ex['krs_expostos'] }}</td>
            <td class="num">{{ $ex['entregas_vinculadas'] }}</td>
            <td class="num">{{ $ex['mitigacao_media_pct'] !== null ? number_format((float)$ex['mitigacao_media_pct'], 1, ',', '.') . '%' : '-' }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif

  @if(count($painel['riscos']) > 0)
    <table>
      <thead>
        <tr>
          <th style="width: 8%">Código</th>
          <th>Evento de Risco</th>
          <th style="width: 12%">Relevância</th>
          <th style="width: 11%">Atuação</th>
          <th style="width: 10%">Inerente</th>
          <th class="num" style="width: 11%">Mitigação</th>
          <th style="width: 15%">Responsáveis</th>
        </tr>
      </thead>
      <tbody>
        @foreach($painel['riscos'] as $r)
          <tr>
            <td><strong>{{ $r['codigo'] }}</strong></td>
            <td>{{ $r['titulo'] }}</td>
            <td>{{ $r['relevancia_label'] }}</td>
            <td>{{ $r['atuacao_label'] }}</td>
            <td><strong>{{ $r['nivel_inerente_label'] }}</strong></td>
            <td class="num">{{ $r['indice_mitigacao_pct'] !== null ? number_format((float)$r['indice_mitigacao_pct'], 1, ',', '.') . '%' : '-' }}</td>
            <td>{{ $r['responsaveis_siglas'] ?: '-' }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>

    <h2>4. Plano de Tratamento (Ações Setoriais, Projetos e Agenda de Revisões)</h2>
    @if(!empty($cronograma['acoes_tratamento']))
      <table>
        <thead>
          <tr>
            <th style="width: 8%">Risco</th>
            <th style="width: 16%">Instrumento</th>
            <th>Ação de Tratamento / Mitigação</th>
            <th style="width: 11%">Unidade</th>
            <th style="width: 12%">Prazo</th>
            <th class="num" style="width: 16%">Situação Real</th>
          </tr>
        </thead>
        <tbody>
          @foreach($cronograma['acoes_tratamento'] as $ac)
            <tr>
              <td><strong>{{ $ac['risco_codigo'] }}</strong></td>
              <td>{{ $ac['tipo'] }}</td>
              <td>{{ $ac['titulo'] }}</td>
              <td>{{ $ac['responsavel'] }}</td>
              <td>{{ $ac['prazo'] }}</td>
              <td class="num">{{ $ac['progresso'] !== '-' ? ($ac['progresso'] . ' · ') : '' }}{{ $ac['situacao'] }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @else
      <p class="muted">Nenhuma entrega setorial, projeto ou providência de tratamento vinculada ao escopo.</p>
    @endif

    @if(!empty($cronograma['agenda_revisoes']))
      <table>
        <thead>
          <tr>
            <th style="width: 9%">Risco</th>
            <th>Título</th>
            <th style="width: 12%">Unidade</th>
            <th style="width: 11%">Nível</th>
            <th style="width: 15%">Próx. Revisão</th>
            <th style="width: 17%">Situação</th>
          </tr>
        </thead>
        <tbody>
          @foreach($cronograma['agenda_revisoes'] as $rev)
            <tr>
              <td><strong>{{ $rev['risco_codigo'] }}</strong></td>
              <td>{{ $rev['risco_titulo'] }}</td>
              <td>{{ $rev['unidade'] }}</td>
              <td>{{ $rev['nivel_inerente'] }}</td>
              <td>{{ $rev['proxima_revisao'] }}</td>
              <td>{{ $rev['situacao'] }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif

    <h2>5. Fichas Estruturadas (Bow-Tie, Estratégia e Contingências)</h2>
    @foreach($painel['riscos'] as $r)
      <div class="risco-bloco">
        <div class="risco-titulo">{{ $r['codigo'] }}. {{ $r['titulo'] }}</div>
        <p style="margin: 0 0 6px 0;"><strong>O que é:</strong> {{ $r['descricao_evento'] }}</p>
        <div style="margin-bottom: 4px;">
          <span class="badge">Relevância: {{ $r['relevancia_label'] }}</span>
          <span class="badge">Atuação: {{ $r['atuacao_label'] }}</span>
          <span class="badge">Inerente: {{ $r['nivel_inerente_label'] }}</span>
          <span class="badge">Residual: {{ $r['nivel_residual_label'] }}</span>
          @if($r['indice_mitigacao_pct'] !== null)
            <span class="badge">Mitigação Real: {{ number_format((float)$r['indice_mitigacao_pct'], 1, ',', '.') }}%</span>
          @endif
          <span class="badge">Status: {{ $r['status_label'] }}</span>
          @if($r['responsaveis_siglas'])
            <span class="badge">Responsáveis: {{ $r['responsaveis_siglas'] }}</span>
          @endif
        </div>

        @if(!empty($r['alertas_dinamicos']['possui_alerta_gatilho']))
          <div class="alerta-box">
            <strong>Alertas Dinâmicos Ativos:</strong>
            {{ $r['alertas_dinamicos']['qtd_entregas_atrasadas'] }} entrega(s) vencida(s) ·
            {{ $r['alertas_dinamicos']['qtd_repactuacoes_pendentes'] }} repactuação(ões) pendente(s).
          </div>
        @endif

        @if(!empty($r['objetivos']))
          <div class="sub-label">Objetivos e KRs Estratégicos Vinculados</div>
          <ul>
            @foreach($r['objetivos'] as $ob)
              <li><strong>{{ $ob['tipo_vinculo_label'] }}:</strong> {{ $ob['nome'] }} @if($ob['eixo_nome'])<span class="muted">({{ $ob['eixo_nome'] }})</span>@endif</li>
            @endforeach
          </ul>
        @endif

        @if(!empty($r['entregas']))
          <div class="sub-label">Ações Setoriais Vinculadas (Planos de Ação)</div>
          <ul>
            @foreach($r['entregas'] as $en)
              <li>
                <strong>[{{ $en['unidade_sigla'] }}] {{ $en['descricao'] }}</strong> —
                {{ $en['papel_label'] }} · Progresso: {{ number_format((float)$en['progresso_realizado'], 1, ',', '.') }}%
                @if($en['atrasada']) <strong>(Em atraso)</strong>@endif
              </li>
            @endforeach
          </ul>
        @endif

        @if(!empty($r['projetos']))
          <div class="sub-label">Projetos Estruturantes Vinculados</div>
          <ul>
            @foreach($r['projetos'] as $pr)
              <li><strong>{{ $pr['nome'] }}</strong> ({{ $pr['papel_label'] }}) — Progresso: {{ number_format((float)$pr['progresso'], 1, ',', '.') }}%</li>
            @endforeach
          </ul>
        @endif

        @if(!empty($r['fatores']))
          <div class="sub-label">Fatores / Causas</div>
          <ul>
            @foreach($r['fatores'] as $f)
              <li><strong>{{ $f['tipo_label'] }} — {{ $f['titulo'] }}</strong>@if($f['descricao']): {{ $f['descricao'] }}@endif</li>
            @endforeach
          </ul>
        @endif

        @if(!empty($r['consequencias']))
          <div class="sub-label">Consequências Potenciais</div>
          <ul>
            @foreach($r['consequencias'] as $c)
              <li><strong>{{ $c['dimensao_label'] }} ({{ $c['severidade'] }}) — {{ $c['titulo'] }}</strong>@if($c['descricao']): {{ $c['descricao'] }}@endif</li>
            @endforeach
          </ul>
        @endif

        @if(!empty($r['medidas_adotadas']))
          <div class="sub-label">Medidas Adotadas / Em Andamento</div>
          <ul>
            @foreach($r['medidas_adotadas'] as $m)
              <li>@if($m['categoria'])<strong>{{ $m['categoria'] }}:</strong> @endif{{ $m['titulo'] }}@if($m['descricao']) — {{ $m['descricao'] }}@endif</li>
            @endforeach
          </ul>
        @endif

        @if(!empty($r['providencias_sugeridas']))
          <div class="sub-label">O que pode ser feito (Providências)</div>
          <ul>
            @foreach($r['providencias_sugeridas'] as $p)
              <li>@if($p['categoria'])<strong>{{ $p['categoria'] }}:</strong> @endif{{ $p['titulo'] }}@if($p['descricao']) — {{ $p['descricao'] }}@endif</li>
            @endforeach
          </ul>
        @endif

        @if(!empty($r['contingencias']))
          <div class="sub-label">Planos de Contingência</div>
          <ul>
            @foreach($r['contingencias'] as $cg)
              <li>
                <strong>{{ $cg['titulo'] }}</strong> [{{ $cg['status_label'] }}] —
                <em>Gatilho:</em> {{ $cg['gatilho'] }} |
                <em>Ação:</em> {{ $cg['acao_contingencial'] }}
                @if($cg['unidade_sigla']) ({{ $cg['unidade_sigla'] }})@endif
              </li>
            @endforeach
          </ul>
        @endif
      </div>
    @endforeach
  @else
    <p class="muted">Nenhum risco institucional cadastrado para os filtros selecionados.</p>
  @endif
</body>
</html>
