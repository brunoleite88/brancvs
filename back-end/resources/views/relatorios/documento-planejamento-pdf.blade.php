<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <title>{{ $doc['titulo_documento'] }} - {{ $doc['plano']['nome'] }}</title>
  <style>
    @page {
      margin: 22mm 16mm 18mm 16mm;
      @top-left {
        content: "{{ $doc['plano']['entidade_sigla'] ?: $doc['plano']['entidade_nome'] }}";
        font-family: "DejaVu Sans", sans-serif;
        font-size: 8pt;
        color: #64748b;
      }
      @top-right {
        content: "{{ $doc['plano']['nome'] }}";
        font-family: "DejaVu Sans", sans-serif;
        font-size: 8pt;
        color: #64748b;
      }
      @bottom-left {
        content: "Documento Final do Planejamento Estratégico";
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

    @page :first {
      @top-left { content: ""; }
      @top-right { content: ""; }
    }

    body {
      font-family: "DejaVu Sans", sans-serif;
      font-size: 9.5pt;
      line-height: 1.5;
      color: #1f2937;
      margin: 0;
    }

    .capa {
      padding: 28mm 10mm 16mm 10mm;
      border-top: 4px solid #1351b4;
      page-break-after: always;
    }
    .capa-orgao {
      font-size: 10pt;
      font-weight: bold;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: #475569;
      margin-bottom: 10px;
    }
    .capa-titulo {
      font-size: 22pt;
      font-weight: bold;
      color: #0f172a;
      line-height: 1.25;
      margin: 0 0 12px 0;
    }
    .capa-plano {
      font-size: 13pt;
      color: #1351b4;
      font-weight: bold;
      margin: 0 0 28px 0;
    }

    table.ficha {
      width: 100%;
      border-collapse: collapse;
      margin-top: 16px;
    }
    table.ficha th,
    table.ficha td {
      border: 1px solid #cbd5e1;
      padding: 6px 9px;
      font-size: 9pt;
      text-align: left;
      vertical-align: top;
    }
    table.ficha th {
      width: 28%;
      background-color: #f8fafc;
      color: #334155;
      font-weight: bold;
    }

    h1.secao {
      font-size: 13.5pt;
      color: #0f172a;
      border-bottom: 2px solid #1351b4;
      padding-bottom: 4px;
      margin: 20px 0 10px 0;
      page-break-after: avoid;
    }
    h2.subsecao {
      font-size: 10.5pt;
      color: #1351b4;
      margin: 12px 0 6px 0;
      page-break-after: avoid;
    }
    p {
      margin: 0 0 8px 0;
      text-align: justify;
    }
    .nota-padrao {
      font-size: 8pt;
      color: #64748b;
      font-style: italic;
      margin-bottom: 6px;
    }

    ul.lista {
      margin: 4px 0 10px 18px;
      padding: 0;
    }
    ul.lista li {
      margin-bottom: 4px;
    }

    table.dados {
      width: 100%;
      border-collapse: collapse;
      margin: 8px 0 14px 0;
    }
    table.dados thead {
      display: table-header-group;
    }
    table.dados th,
    table.dados td {
      border: 1px solid #dbe2ea;
      padding: 5px 7px;
      font-size: 8.5pt;
      vertical-align: top;
      text-align: left;
    }
    table.dados th {
      background-color: #f1f5f9;
      color: #334155;
      font-weight: bold;
    }
    table.dados .num {
      text-align: right;
      white-space: nowrap;
    }

    .eixo-bloco {
      margin-bottom: 12px;
      page-break-inside: avoid;
    }
    .eixo-titulo {
      background-color: #f8fafc;
      padding: 6px 8px;
      font-weight: bold;
      font-size: 9.5pt;
      color: #0f172a;
      border-bottom: 1px solid #cbd5e1;
      margin-bottom: 6px;
    }
    .kr-item {
      margin-left: 12px;
      color: #334155;
      font-size: 8.5pt;
    }
    .fundamentacao {
      font-size: 8pt;
      color: #475569;
      margin-top: 2px;
    }
  </style>
</head>
<body>
  <div class="capa">
    <div class="capa-orgao">
      {{ $doc['plano']['entidade_nome'] }}@if($doc['plano']['entidade_sigla']) ({{ $doc['plano']['entidade_sigla'] }})@endif
    </div>
    <h1 class="capa-titulo">{{ $doc['titulo_documento'] }}</h1>
    <div class="capa-plano">{{ $doc['plano']['nome'] }}</div>

    <table class="ficha">
      <tr>
        <th>Unidade Responsável</th>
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
        <td>{{ $doc['totais']['projetos_estruturantes'] }} projetos estruturantes e grupos transversais vinculados</td>
      </tr>
      @endif
      @if(!empty($doc['opcoes']['incluir_riscos_estrategicos']))
      <tr>
        <th>Gestão de Riscos</th>
        <td>{{ $doc['totais']['riscos_estrategicos'] ?? 0 }} riscos institucionais mapeados ({{ $doc['secoes']['riscos_estrategicos']['resumo']['criticos_altos'] ?? 0 }} críticos/altos)</td>
      </tr>
      @endif
      <tr>
        <th>Emissão</th>
        <td>{{ $doc['plano']['gerado_em'] }}</td>
      </tr>
    </table>
  </div>

  <h1 class="secao">1. Introdução</h1>
  @if($doc['secoes']['introducao']['origem'] === 'default')
    <div class="nota-padrao">Texto institucional padrão aplicado (plano sem texto específico cadastrado).</div>
  @endif
  @foreach($doc['secoes']['introducao']['paragrafos'] as $p)
    <p>{{ $p }}</p>
  @endforeach

  <h1 class="secao">2. Histórico Institucional</h1>
  @if($doc['secoes']['historico']['origem'] === 'default')
    <div class="nota-padrao">Texto institucional padrão aplicado (plano sem histórico específico cadastrado).</div>
  @endif
  @foreach($doc['secoes']['historico']['paragrafos'] as $p)
    <p>{{ $p }}</p>
  @endforeach

  <h1 class="secao">3. Referencial Estratégico</h1>
  <table class="ficha">
    <tr>
      <th>Missão</th>
      <td>{{ $doc['secoes']['referencial']['missao'] ?: 'Não informada.' }}</td>
    </tr>
    <tr>
      <th>Visão</th>
      <td>{{ $doc['secoes']['referencial']['visao'] ?: 'Não informada.' }}</td>
    </tr>
    <tr>
      <th>Valores</th>
      <td>
        @if(!empty($doc['secoes']['referencial']['valores']))
          <ul class="lista">
            @foreach($doc['secoes']['referencial']['valores'] as $v)
              <li>{{ $v }}</li>
            @endforeach
          </ul>
        @else
          Não informados.
        @endif
      </td>
    </tr>
    <tr>
      <th>Resultados Institucionais</th>
      <td>
        @if(!empty($doc['secoes']['referencial']['resultados_institucionais']))
          <ul class="lista">
            @foreach($doc['secoes']['referencial']['resultados_institucionais'] as $r)
              <li>{{ $r }}</li>
            @endforeach
          </ul>
        @else
          Não informados.
        @endif
      </td>
    </tr>
  </table>

  @if($doc['opcoes']['incluir_swot'] || $doc['opcoes']['incluir_pestal'])
    <h1 class="secao">4. Análises Internas e Externas</h1>

    @if($doc['opcoes']['incluir_swot'])
      <h2 class="subsecao">4.1 Matriz SWOT / FOFA</h2>
      @if($doc['secoes']['analises']['possui_swot'])
        <table class="dados">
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
                <ul class="lista">
                  @forelse($doc['secoes']['analises']['swot']['forcas']['itens'] as $item)
                    <li>{{ $item }}</li>
                  @empty
                    <li>Não informado.</li>
                  @endforelse
                </ul>
              </td>
              <td>
                <strong>{{ $doc['secoes']['analises']['swot']['oportunidades']['titulo'] }}</strong>
                <ul class="lista">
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
                <ul class="lista">
                  @forelse($doc['secoes']['analises']['swot']['fraquezas']['itens'] as $item)
                    <li>{{ $item }}</li>
                  @empty
                    <li>Não informado.</li>
                  @endforelse
                </ul>
              </td>
              <td>
                <strong>{{ $doc['secoes']['analises']['swot']['ameacas']['titulo'] }}</strong>
                <ul class="lista">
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
      @else
        <p>Matriz SWOT / FOFA não registrada para este planejamento.</p>
      @endif
    @endif

    @if($doc['opcoes']['incluir_pestal'])
      <h2 class="subsecao">4.2 Diagnóstico Macroambiental (PESTAL)</h2>
      @if($doc['secoes']['analises']['possui_pestal'])
        <table class="dados">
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
                    <ul class="lista">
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
      @else
        <p>Diagnóstico PESTAL não registrado para este planejamento.</p>
      @endif
    @endif
  @endif

  <h1 class="secao">5. Mapa Estratégico</h1>
  @forelse($doc['secoes']['mapa_estrategico'] as $eixo)
    <div class="eixo-bloco">
      <div class="eixo-titulo" style="border-left: 4px solid {{ $eixo['cor'] }};">
        {{ $eixo['nome'] }}
        <span style="font-weight: normal; color: #64748b; font-size: 8.5pt;">
          ({{ $eixo['qtd_objetivos'] }} objetivos · {{ $eixo['qtd_krs'] }} KRs · {{ $eixo['qtd_entregas'] }} entregas vinculadas)
        </span>
      </div>
      <ul class="lista">
        @foreach($eixo['objetivos'] as $obj)
          <li>{{ $obj['nome'] }}</li>
        @endforeach
      </ul>
    </div>
  @empty
    <p>Nenhum eixo ou objetivo cadastrado neste planejamento.</p>
  @endforelse

  @if($doc['opcoes']['incluir_objetivos_metas'])
    <h1 class="secao">6. Plano de Objetivos e Metas</h1>
    @forelse($doc['secoes']['plano_objetivos_metas'] as $eixo)
      <h2 class="subsecao" style="border-left: 3px solid {{ $eixo['cor'] }}; padding-left: 6px; color: #0f172a;">
        {{ $eixo['nome'] }}
      </h2>
      <table class="dados">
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
                  <div class="fundamentacao">{{ $obj['fundamentacao'] }}</div>
                @endif
              </td>
              <td class="num"><strong>{{ $obj['qtd_entregas'] }}</strong></td>
              <td class="num">{{ $obj['qtd_unidades'] }}</td>
            </tr>
            @foreach($obj['krs'] as $kr)
              <tr>
                <td>
                  <div class="kr-item">{{ $kr['nome'] }}</div>
                  @if(!empty($kr['fundamentacao']))
                    <div class="fundamentacao" style="margin-left: 12px;">{{ $kr['fundamentacao'] }}</div>
                  @endif
                </td>
                <td class="num">{{ $kr['qtd_entregas'] }}</td>
                <td class="num">{{ $kr['qtd_unidades'] }}</td>
              </tr>
            @endforeach
          @endforeach
        </tbody>
      </table>
    @empty
      <p>Sem objetivos e metas registrados.</p>
    @endforelse
  @endif

  @if($doc['opcoes']['incluir_planos_acao'])
    <h1 class="secao">7. Síntese dos Planos de Ação Setoriais</h1>
    <table class="ficha" style="margin-bottom: 10px;">
      <tr>
        <th>Total de Planos Setoriais</th>
        <td>{{ $doc['secoes']['sintese_planos_acao']['resumo']['total_planos'] }} planos em {{ $doc['secoes']['sintese_planos_acao']['resumo']['total_unidades'] }} unidades</td>
      </tr>
      <tr>
        <th>Total de Entregas</th>
        <td>{{ $doc['secoes']['sintese_planos_acao']['resumo']['total_entregas'] }} entregas registradas nos planos setoriais</td>
      </tr>
    </table>

    @if(!empty($doc['secoes']['sintese_planos_acao']['planos']))
      <table class="dados">
        <thead>
          <tr>
            <th style="width: 12%;">Unidade</th>
            <th>Plano de Ação Setorial</th>
            <th style="width: 22%;">Gestor</th>
            <th style="width: 18%;">Vigência</th>
            <th style="width: 10%;" class="num">Entregas</th>
          </tr>
        </thead>
        <tbody>
          @foreach($doc['secoes']['sintese_planos_acao']['planos'] as $pl)
            <tr>
              <td><strong>{{ $pl['unidade_sigla'] }}</strong></td>
              <td>{{ $pl['nome'] }}</td>
              <td>{{ $pl['gestor'] }}</td>
              <td>{{ $pl['data_inicio'] }} a {{ $pl['data_fim'] }}</td>
              <td class="num">{{ $pl['qtd_entregas'] }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @else
      <p>Nenhum plano de ação setorial vinculado a este planejamento até o momento.</p>
    @endif
  @endif

  @if($doc['opcoes']['incluir_projetos_estruturantes'])
    <h1 class="secao">8. Projetos Estruturantes e Grupos Transversais</h1>
    <table class="ficha" style="margin-bottom: 10px;">
      <tr>
        <th>Projetos e Grupos</th>
        <td>{{ $doc['secoes']['projetos_estruturantes']['resumo']['total_projetos'] }} iniciativas vinculadas ao ciclo</td>
      </tr>
      <tr>
        <th>Marcos / Entregáveis Mapeados</th>
        <td>{{ $doc['secoes']['projetos_estruturantes']['resumo']['total_marcos'] }} entregas programadas</td>
      </tr>
    </table>

    @if(!empty($doc['secoes']['projetos_estruturantes']['projetos']))
      <table class="dados">
        <thead>
          <tr>
            <th style="width: 10%;">Código</th>
            <th>Projeto / Objetivo</th>
            <th style="width: 24%;">Líder e Unidades Envolvidas</th>
            <th style="width: 22%;">KRs Vinculados / Horizonte</th>
          </tr>
        </thead>
        <tbody>
          @foreach($doc['secoes']['projetos_estruturantes']['projetos'] as $pr)
            <tr>
              <td><strong>{{ $pr['codigo'] }}</strong></td>
              <td>
                <strong>{{ $pr['titulo'] }}</strong>
                <div class="fundamentacao">{{ $pr['tipo'] }}</div>
                @if(!empty($pr['objetivo']))
                  <div class="fundamentacao">{{ $pr['objetivo'] }}</div>
                @endif
              </td>
              <td>
                <strong>Líder:</strong> {{ $pr['lider'] }}
                <div class="fundamentacao"><strong>Participantes:</strong> {{ $pr['unidades_participantes'] }}</div>
              </td>
              <td>
                <div>{{ $pr['krs_vinculados'] }}</div>
                <div class="fundamentacao">{{ $pr['prazo'] }}</div>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @else
      <p>Nenhum projeto estruturante vinculado a este planejamento.</p>
    @endif
  @endif

  @if(!empty($doc['opcoes']['incluir_riscos_estrategicos']))
    <h1 class="secao">9. Matriz e Gestão de Riscos Estratégicos</h1>
    @php($riscosSec = $doc['secoes']['riscos_estrategicos'])
    <table class="ficha" style="margin-bottom: 10px;">
      <tr>
        <th>Riscos Mapeados</th>
        <td>{{ $riscosSec['resumo']['total_riscos'] }} risco(s) ativo(s) ({{ $riscosSec['resumo']['criticos_altos'] }} críticos ou altos · {{ $riscosSec['resumo']['atuacao_maxima'] }} em atuação máxima)</td>
      </tr>
      <tr>
        <th>Mitigação / Contingências</th>
        <td>
          Mitigação média real: {{ $riscosSec['resumo']['mitigacao_media_pct'] !== null ? number_format((float) $riscosSec['resumo']['mitigacao_media_pct'], 1, ',', '.') . '%' : 'Sem ações vinculadas' }}
          · Contingências em alerta/acionadas: {{ $riscosSec['resumo']['contingencias_alerta'] }}
        </td>
      </tr>
    </table>

    @if(!empty($riscosSec['riscos']))
      <table class="dados">
        <thead>
          <tr>
            <th style="width: 9%;">Código</th>
            <th>Risco / Evento e KRs Expostos</th>
            <th style="width: 18%;">Classificação</th>
            <th style="width: 14%;">Responsáveis</th>
            <th style="width: 14%;" class="num">Mitigação</th>
          </tr>
        </thead>
        <tbody>
          @foreach($riscosSec['riscos'] as $rk)
            <tr>
              <td><strong>{{ $rk['codigo'] }}</strong></td>
              <td>
                <strong>{{ $rk['titulo'] }}</strong>
                <div class="fundamentacao">{{ $rk['descricao_evento'] }}</div>
                @if($rk['krs_vinculados'] !== '—')
                  <div class="fundamentacao"><strong>KRs/Objetivos:</strong> {{ $rk['krs_vinculados'] }}</div>
                @endif
              </td>
              <td>
                <div><strong>{{ $rk['nivel_inerente'] }}</strong> (Res.: {{ $rk['nivel_residual'] }})</div>
                <div class="fundamentacao">Rel.: {{ $rk['relevancia'] }} · At.: {{ $rk['atuacao'] }}</div>
              </td>
              <td>
                <div>{{ $rk['responsaveis'] }}</div>
                <div class="fundamentacao">{{ $rk['status'] }}</div>
              </td>
              <td class="num">
                {{ $rk['indice_mitigacao_pct'] !== null ? number_format((float) $rk['indice_mitigacao_pct'], 1, ',', '.') . '%' : '—' }}
                <div class="fundamentacao">{{ $rk['qtd_acoes'] }} ação(ões)</div>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @else
      <p>Nenhum risco estratégico mapeado para este ciclo.</p>
    @endif
  @endif
</body>
</html>
