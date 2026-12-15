@php
  use App\V2\GestaoRiscos\GestaoRiscosCatalogos;
  use App\V2\GestaoRiscos\GestaoRiscosPdfExporter;

  $escopo = $painel['escopo_documento'] ?? [];
  $entidadeNome = (string) ($escopo['entidade_nome'] ?? 'Instituição');
  $entidadeSigla = (string) ($escopo['entidade_sigla'] ?? '');
  $orgaoUpper = mb_strtoupper($entidadeNome, 'UTF-8');
  $orgaoComSigla = $orgaoUpper . ($entidadeSigla !== '' ? " ({$entidadeSigla})" : '');
  $localUpper = mb_strtoupper((string) ($escopo['local_emissao'] ?? 'BRASIL'), 'UTF-8');
  $anoEmissao = (string) ($escopo['ano_emissao'] ?? date('Y'));
  $fonteRodape = 'Fonte: ' . ($entidadeSigla ?: $entidadeNome) . " / SIGMA ({$anoEmissao}).";

  $unidadeEscopo = $escopo['unidade'] ?? null;
  $plEscopo = $escopo['planejamento'] ?? null;
  $tituloDocumento = $unidadeEscopo
      ? "Plano de Gestão de Riscos — {$unidadeEscopo['sigla']}"
      : 'Plano de Gestão de Riscos Institucionais';
  $subtituloCapa = $plEscopo
      ? "{$plEscopo['nome']} ({$plEscopo['periodo']})"
      : ($escopo['abrangencia_label'] ?? 'Escopo Institucional');

  $resumo = $painel['resumo'];
  $governanca = $painel['governanca_unidades'] ?? [];
  $cronograma = $painel['cronograma_tratamento'] ?? ['acoes_tratamento' => [], 'agenda_revisoes' => []];
  $matriz = $painel['matriz'] ?? ['colunas' => [], 'linhas' => []];
  $matrizPI = $painel['matriz_probabilidade_impacto'] ?? ['colunas' => [], 'linhas' => []];
  $mitigacaoGlobal = $resumo['indice_mitigacao_medio'] !== null
      ? number_format((float) $resumo['indice_mitigacao_medio'], 1, ',', '.') . '%'
      : 'Sem ações vinculadas';

  $quadroNum = 0;
  $tabelaNum = 0;
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <title>{{ $tituloDocumento }}</title>
  @include('relatorios.partials.abnt-riscos-styles')
</head>
<body>

  {{-- CAPA ABNT (não contada e não numerada) --}}
  <div class="capa" data-no-num="1">
    <table class="pagina-pre">
      <tr>
        <td class="pre-topo">
          <div class="orgao-capa">{{ $orgaoComSigla }}</div>
          @if($unidadeEscopo)
            <div class="unidade-capa">{{ $unidadeEscopo['sigla'] }} – {{ $unidadeEscopo['nome'] }}</div>
          @endif
        </td>
      </tr>
      <tr>
        <td class="pre-centro">
          <div class="titulo-capa">{{ mb_strtoupper($tituloDocumento, 'UTF-8') }}</div>
          <div class="subtitulo-capa">{{ $subtituloCapa }}</div>
        </td>
      </tr>
      <tr>
        <td class="pre-rodape">
          <div>{{ $localUpper }}</div>
          <div>{{ $anoEmissao }}</div>
        </td>
      </tr>
    </table>
  </div>

  {{-- FOLHA DE ROSTO / FICHA TÉCNICA ABNT (página 1 implícita, sem exibição do número) --}}
  <div class="folha-rosto" data-no-num="1">
    <table class="pagina-pre">
      <tr>
        <td class="pre-topo">
          <div class="orgao-capa">{{ $orgaoComSigla }}</div>
        </td>
      </tr>
      <tr>
        <td class="pre-rosto-corpo">
          <div class="titulo-capa" style="font-size: 14pt; margin-bottom: 6pt;">{{ mb_strtoupper($tituloDocumento, 'UTF-8') }}</div>
          <div class="subtitulo-capa" style="font-size: 12pt;">{{ $subtituloCapa }}</div>

          <div class="natureza-abnt">
            Documento oficial consolidador do Plano de Gestão de Riscos Institucionais da {{ $entidadeNome }}{{ $entidadeSigla !== '' ? " ({$entidadeSigla})" : '' }}, reunindo governança por unidade organizacional, parâmetros metodológicos, matrizes de priorização (Relevância × Atuação e Probabilidade × Impacto), exposição estratégica, plano de tratamento e fichas analíticas Bow-Tie para o ciclo vigente.
          </div>

          <div class="ficha-titulo">Ficha Técnica do Plano de Gestão de Riscos</div>
          <table class="abnt-quadro">
            <tbody>
              <tr>
                <th style="width: 32%;">Abrangência</th>
                <td>{{ $escopo['abrangencia_label'] ?? 'Institucional' }}</td>
              </tr>
              @if($unidadeEscopo)
                <tr>
                  <th>Unidade / Gestor Titular</th>
                  <td>{{ $unidadeEscopo['sigla'] }} – {{ $unidadeEscopo['nome'] }} ({{ $unidadeEscopo['gestor'] ?: 'Gestor não designado' }})</td>
                </tr>
              @endif
              @if($plEscopo)
                <tr>
                  <th>Ciclo Referencial</th>
                  <td>{{ $plEscopo['nome'] }} ({{ $plEscopo['periodo'] }})</td>
                </tr>
              @endif
              @if($plEscopo && (!empty($plEscopo['missao']) || !empty($plEscopo['visao'])))
                <tr>
                  <th>Referencial Estratégico</th>
                  <td>
                    @if(!empty($plEscopo['missao']))<strong>Missão:</strong> {{ $plEscopo['missao'] }}@endif
                    @if(!empty($plEscopo['missao']) && !empty($plEscopo['visao']))<br>@endif
                    @if(!empty($plEscopo['visao']))<strong>Visão:</strong> {{ $plEscopo['visao'] }}@endif
                  </td>
                </tr>
              @endif
              <tr>
                <th>Carteira Consolidada</th>
                <td>
                  {{ $resumo['total_riscos'] }} risco(s) mapeado(s) ({{ $resumo['criticos_altos'] }} críticos/altos · {{ $resumo['atuacao_maxima'] }} atuação máxima · mitigação média real: {{ $mitigacaoGlobal }})
                </td>
              </tr>
              @if(!empty($escopo['filtros_aplicados']))
                <tr>
                  <th>Filtros Aplicados</th>
                  <td>{{ implode(' | ', $escopo['filtros_aplicados']) }}</td>
                </tr>
              @endif
              <tr>
                <th>Data e Hora de Emissão</th>
                <td>{{ $painel['gerado_em'] }}</td>
              </tr>
            </tbody>
          </table>
        </td>
      </tr>
      <tr>
        <td class="pre-rodape">
          <div>{{ $localUpper }}</div>
          <div>{{ $anoEmissao }}</div>
        </td>
      </tr>
    </table>
  </div>

  {{-- SUMÁRIO ABNT (NBR 6027) --}}
  <div class="sumario" data-no-num="1">
    <div class="sumario-titulo">SUMÁRIO</div>
    <table class="sumario-tabela">
      <tbody>
        @foreach($capitulos as $cap)
          <tr class="sumario-cap">
            <td class="sumario-tit">{{ $cap['codigo'] }} {{ mb_strtoupper($cap['titulo'], 'UTF-8') }}</td>
            <td class="sumario-pag">{{ $sumarioPaginas[$cap['id']] ?? '—' }}</td>
          </tr>
          @foreach($cap['subsecoes'] as $sub)
            <tr class="sumario-sub">
              <td class="sumario-tit">{{ $sub['codigo'] }} {{ $sub['titulo'] }}</td>
              <td class="sumario-pag">{{ $sumarioPaginas[$sub['id']] ?? '—' }}</td>
            </tr>
          @endforeach
        @endforeach
      </tbody>
    </table>
  </div>

  {{-- ================= CAPÍTULO 01 ================= --}}
  @php $cap1 = $capitulos[0]; @endphp
  <div class="divisoria" data-no-num="1" data-divisoria-bg="1" data-toc-id="{{ $cap1['id'] }}">
    <table class="divisoria-tabela">
      <tr>
        <td class="divisoria-topo">
          <div class="divisoria-entidade">{{ $orgaoComSigla }}</div>
          <div class="divisoria-rotulo">{{ $cap1['rotulo'] }}</div>
          <div class="divisoria-fio"></div>
        </td>
      </tr>
      <tr>
        <td class="divisoria-centro">
          <div class="divisoria-titulo">{{ $cap1['codigo'] }} {{ mb_strtoupper($cap1['titulo'], 'UTF-8') }}</div>
          <div class="divisoria-roteiro">
            <div class="divisoria-roteiro-label">SEÇÕES DO CAPÍTULO</div>
            @foreach($cap1['subsecoes'] as $sub)
              <div class="divisoria-roteiro-item">{{ $sub['codigo'] }} {{ $sub['titulo'] }}</div>
            @endforeach
          </div>
        </td>
      </tr>
      <tr>
        <td class="divisoria-rodape">{{ $tituloDocumento }} — {{ $subtituloCapa }}</td>
      </tr>
    </table>
  </div>

  <h2 class="abnt-sec2 primeira" data-toc-id="sec-1-1">1.1 Panorama Consolidado da Carteira de Riscos</h2>
  <p class="abnt">
    Este capítulo apresenta o panorama executivo da carteira de riscos institucionais abrangida pelo escopo selecionado, consolidando os indicadores quantitativos de criticidade, prontidão contingencial, alinhamento estratégico aos resultados-chave (KRs) e grau médio de mitigação aferido nas ações vinculadas.
  </p>

  @php $tabelaNum++; @endphp
  <div class="bloco-coeso">
    <div class="legenda-tabela">Tabela {{ $tabelaNum }} – Indicadores consolidados da carteira de riscos institucionais</div>
    <table class="abnt-tabela">
      <thead>
        <tr>
          <th style="width: 65%;">Indicador de Monitoramento</th>
          <th class="num" style="width: 35%;">Valor Apurado</th>
        </tr>
      </thead>
      <tbody>
        <tr><td>Riscos Mapeados no Escopo</td><td class="num"><strong>{{ $resumo['total_riscos'] }}</strong></td></tr>
        <tr><td>Riscos Classificados como Críticos ou Altos</td><td class="num"><strong>{{ $resumo['criticos_altos'] }}</strong></td></tr>
        <tr><td>Riscos com Necessidade de Atuação Máxima</td><td class="num">{{ $resumo['atuacao_maxima'] }}</td></tr>
        <tr><td>Planos de Contingência em Alerta ou Acionados</td><td class="num">{{ $resumo['contingencias_alerta_acionadas'] }}</td></tr>
        <tr><td>Resultados-Chave (KRs) Expostos</td><td class="num">{{ $resumo['krs_expostos'] }}</td></tr>
        <tr><td>Entregas Setoriais e Projetos Estruturantes Vinculados</td><td class="num">{{ $resumo['entregas_vinculadas'] }} entregas · {{ $resumo['projetos_vinculados'] }} projetos</td></tr>
        <tr><td>Índice de Mitigação Média Real</td><td class="num"><strong>{{ $mitigacaoGlobal }}</strong></td></tr>
      </tbody>
    </table>
    <div class="fonte-tabela">{{ $fonteRodape }}</div>
  </div>

  <h2 class="abnt-sec2" data-toc-id="sec-1-2">1.2 Governança e Responsabilidades por Unidade</h2>
  @if(!empty($governanca))
    @php $quadroNum++; @endphp
    <div class="legenda-tabela">Quadro {{ $quadroNum }} – Governança e papéis das unidades na gestão de riscos</div>
    <table class="abnt-quadro">
      <thead>
        <tr>
          <th style="width: 11%;">Sigla</th>
          <th style="width: 26%;">Unidade Organizacional</th>
          <th style="width: 20%;">Gestor Titular</th>
          <th style="width: 24%;">Papéis na Gestão de Riscos</th>
          <th class="num" style="width: 19%;">Carteira Vinculada</th>
        </tr>
      </thead>
      <tbody>
        @foreach($governanca as $g)
          <tr>
            <td class="center"><strong>{{ $g['sigla'] }}</strong></td>
            <td>{{ $g['nome'] }}</td>
            <td class="center">{{ $g['gestor'] }}</td>
            <td>{{ $g['papeis'] }}</td>
            <td class="center">{{ $g['riscos_gestora'] }} gest. · {{ $g['entregas_qtd'] }} ent. · {{ $g['contingencias_qtd'] }} cont.</td>
          </tr>
        @endforeach
      </tbody>
    </table>
    <div class="fonte-tabela">{{ $fonteRodape }}</div>
  @else
    <p class="nota-padrao">Nenhuma unidade vinculada aos riscos no escopo selecionado.</p>
  @endif

  {{-- ================= CAPÍTULO 02 ================= --}}
  @php $cap2 = $capitulos[1]; @endphp
  <div class="divisoria" data-no-num="1" data-divisoria-bg="1" data-toc-id="{{ $cap2['id'] }}">
    <table class="divisoria-tabela">
      <tr>
        <td class="divisoria-topo">
          <div class="divisoria-entidade">{{ $orgaoComSigla }}</div>
          <div class="divisoria-rotulo">{{ $cap2['rotulo'] }}</div>
          <div class="divisoria-fio"></div>
        </td>
      </tr>
      <tr>
        <td class="divisoria-centro">
          <div class="divisoria-titulo">{{ $cap2['codigo'] }} {{ mb_strtoupper($cap2['titulo'], 'UTF-8') }}</div>
          <div class="divisoria-roteiro">
            <div class="divisoria-roteiro-label">SEÇÕES DO CAPÍTULO</div>
            @foreach($cap2['subsecoes'] as $sub)
              <div class="divisoria-roteiro-item">{{ $sub['codigo'] }} {{ $sub['titulo'] }}</div>
            @endforeach
          </div>
        </td>
      </tr>
      <tr>
        <td class="divisoria-rodape">{{ $tituloDocumento }} — {{ $subtituloCapa }}</td>
      </tr>
    </table>
  </div>

  <h2 class="abnt-sec2 primeira" data-toc-id="sec-2-1">2.1 Parâmetros de Classificação Institucional</h2>
  <p class="abnt">
    A priorização dos riscos institucionais combina duas perspectivas complementares: a avaliação estratégica de Relevância e Necessidade de Atuação (matriz 4×4) e a avaliação clássica de Probabilidade e Impacto (matriz 5×5), assegurando rigor analítico na alocação de esforços preventivos e contingenciais.
  </p>

  @php $quadroNum++; @endphp
  <div class="bloco-coeso">
    <div class="legenda-tabela">Quadro {{ $quadroNum }} – Escalas institucionais de Relevância e Necessidade de Atuação</div>
    <table class="abnt-quadro">
      <thead>
        <tr>
          <th style="width: 50%;">Relevância (Afetação à Missão)</th>
          <th style="width: 50%;">Necessidade de Atuação (Urgência)</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td>
            <ul class="abnt-lista" style="margin-left: 0; font-size: 9pt;">
              @foreach($catalogos['relevancias'] as $rel)
                <li><strong>{{ $rel['label'] }} (peso {{ $rel['peso'] }}):</strong> {{ $rel['descricao'] }}</li>
              @endforeach
            </ul>
          </td>
          <td>
            <ul class="abnt-lista" style="margin-left: 0; font-size: 9pt;">
              @foreach($catalogos['atuacoes'] as $at)
                <li><strong>{{ $at['label'] }} (peso {{ $at['peso'] }}):</strong> {{ $at['descricao'] }}</li>
              @endforeach
            </ul>
          </td>
        </tr>
      </tbody>
    </table>
    <div class="fonte-tabela">{{ $fonteRodape }}</div>
  </div>

  @php $quadroNum++; @endphp
  <div class="bloco-coeso">
    <div class="legenda-tabela">Quadro {{ $quadroNum }} – Escalas técnicas de Probabilidade e Impacto (1 a 5)</div>
    <table class="abnt-quadro">
      <thead>
        <tr>
          <th style="width: 50%;">Probabilidade (Chance de Ocorrência)</th>
          <th style="width: 50%;">Impacto (Severidade Institucional)</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td>
            <ul class="abnt-lista" style="margin-left: 0; font-size: 9pt;">
              @foreach($catalogos['probabilidades'] as $pr)
                <li><strong>{{ $pr['value'] }} – {{ $pr['label'] }}:</strong> {{ $pr['descricao'] }}</li>
              @endforeach
            </ul>
          </td>
          <td>
            <ul class="abnt-lista" style="margin-left: 0; font-size: 9pt;">
              @foreach($catalogos['impactos'] as $im)
                <li><strong>{{ $im['value'] }} – {{ $im['label'] }}:</strong> {{ $im['descricao'] }}</li>
              @endforeach
            </ul>
          </td>
        </tr>
      </tbody>
    </table>
    <div class="fonte-tabela">{{ $fonteRodape }}</div>
  </div>

  <h2 class="abnt-sec2" data-toc-id="sec-2-2">2.2 Matriz de Priorização (Relevância × Atuação)</h2>
  @php $quadroNum++; @endphp
  <div class="bloco-coeso">
    <div class="legenda-tabela">Quadro {{ $quadroNum }} – Distribuição de riscos na Matriz de Priorização (Relevância × Atuação)</div>
    <table class="abnt-matriz">
      <thead>
        <tr>
          <th style="width: 24%;">Relevância \ Atuação</th>
          @foreach($matriz['colunas'] as $col)
            <th class="center">{{ $col['label'] }}</th>
          @endforeach
        </tr>
      </thead>
      <tbody>
        @foreach($matriz['linhas'] as $linha)
          <tr>
            <th>{{ $linha['relevancia_label'] }}</th>
            @foreach($linha['celulas'] as $cel)
              @php $cor = GestaoRiscosCatalogos::coresHeatmap($cel['nivel'], (int) ($cel['intensidade'] ?? 0)); @endphp
              <td style="background-color: #{{ $cor['bg'] }}; color: #{{ $cor['fg'] }};">
                <span class="hm-num">{{ $cel['total'] }}</span>
                <span class="hm-sub" style="color: #{{ $cor['sub'] }};">{{ $cel['nivel_label'] ?? $cel['nivel'] }}</span>
              </td>
            @endforeach
          </tr>
        @endforeach
      </tbody>
    </table>
    <div class="fonte-tabela">{{ $fonteRodape }} Nota: tonalidade varia conforme a classificação e a concentração de riscos na célula.</div>
  </div>

  <h2 class="abnt-sec2" data-toc-id="sec-2-3">2.3 Matriz de Risco (Probabilidade × Impacto)</h2>
  @php $quadroNum++; @endphp
  <div class="bloco-coeso">
    <div class="legenda-tabela">Quadro {{ $quadroNum }} – Distribuição de riscos na Matriz de Risco (Probabilidade × Impacto 5×5)</div>
    <table class="abnt-matriz">
      <thead>
        <tr>
          <th style="width: 22%;">Probabilidade \ Impacto</th>
          @foreach($matrizPI['colunas'] as $col)
            <th class="center">{{ $col['value'] }} – {{ $col['label'] }}</th>
          @endforeach
        </tr>
      </thead>
      <tbody>
        @foreach($matrizPI['linhas'] as $linha)
          <tr>
            <th>{{ $linha['probabilidade'] }} – {{ $linha['probabilidade_label'] }}</th>
            @foreach($linha['celulas'] as $cel)
              @php $cor = GestaoRiscosCatalogos::coresHeatmap($cel['nivel'], (int) ($cel['intensidade'] ?? 0)); @endphp
              <td style="background-color: #{{ $cor['bg'] }}; color: #{{ $cor['fg'] }};">
                <span class="hm-num">{{ $cel['total'] }}</span>
                <span class="hm-sub" style="color: #{{ $cor['sub'] }};">{{ $cel['nivel_label'] }} · {{ $cel['score'] }}</span>
              </td>
            @endforeach
          </tr>
        @endforeach
      </tbody>
    </table>
    <div class="fonte-tabela">{{ $fonteRodape }} Nota: score P×I (Baixo: 1–4 · Médio: 5–9 · Alto: 10–15 · Crítico: 16–25).</div>
  </div>

  {{-- ================= CAPÍTULO 03 ================= --}}
  @php $cap3 = $capitulos[2]; @endphp
  <div class="divisoria" data-no-num="1" data-divisoria-bg="1" data-toc-id="{{ $cap3['id'] }}">
    <table class="divisoria-tabela">
      <tr>
        <td class="divisoria-topo">
          <div class="divisoria-entidade">{{ $orgaoComSigla }}</div>
          <div class="divisoria-rotulo">{{ $cap3['rotulo'] }}</div>
          <div class="divisoria-fio"></div>
        </td>
      </tr>
      <tr>
        <td class="divisoria-centro">
          <div class="divisoria-titulo">{{ $cap3['codigo'] }} {{ mb_strtoupper($cap3['titulo'], 'UTF-8') }}</div>
          <div class="divisoria-roteiro">
            <div class="divisoria-roteiro-label">SEÇÕES DO CAPÍTULO</div>
            @foreach($cap3['subsecoes'] as $sub)
              <div class="divisoria-roteiro-item">{{ $sub['codigo'] }} {{ $sub['titulo'] }}</div>
            @endforeach
          </div>
        </td>
      </tr>
      <tr>
        <td class="divisoria-rodape">{{ $tituloDocumento }} — {{ $subtituloCapa }}</td>
      </tr>
    </table>
  </div>

  <h2 class="abnt-sec2 primeira" data-toc-id="sec-3-1">3.1 Exposição Estratégica por Eixo Temático</h2>
  @if(!empty($painel['exposicao_por_eixo']))
    @php $tabelaNum++; @endphp
    <div class="legenda-tabela">Tabela {{ $tabelaNum }} – Exposição dos eixos temáticos estratégicos aos riscos mapeados</div>
    <table class="abnt-tabela">
      <thead>
        <tr>
          <th>Eixo Temático</th>
          <th class="num" style="width: 10%;">Riscos</th>
          <th class="num" style="width: 13%;">Críticos/Altos</th>
          <th class="num" style="width: 12%;">KRs Expostos</th>
          <th class="num" style="width: 13%;">Ações Setoriais</th>
          <th class="num" style="width: 14%;">Mitigação Real</th>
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
            <td class="num">{{ $ex['mitigacao_media_pct'] !== null ? number_format((float)$ex['mitigacao_media_pct'], 1, ',', '.') . '%' : '—' }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
    <div class="fonte-tabela">{{ $fonteRodape }}</div>
  @else
    <p class="nota-padrao">Nenhum eixo temático estratégico vinculado diretamente aos riscos do escopo selecionado.</p>
  @endif

  <h2 class="abnt-sec2" data-toc-id="sec-3-2">3.2 Inventário Consolidado de Riscos</h2>
  @if(count($painel['riscos']) > 0)
    @php $tabelaNum++; @endphp
    <div class="legenda-tabela">Tabela {{ $tabelaNum }} – Inventário consolidado dos riscos institucionais no escopo</div>
    <table class="abnt-tabela">
      <thead>
        <tr>
          <th style="width: 7%;">Cód.</th>
          <th>Evento de Risco</th>
          <th style="width: 10%;">Relevância</th>
          <th style="width: 9%;">Atuação</th>
          <th style="width: 9%;">P × I</th>
          <th style="width: 9%;">Inerente</th>
          <th style="width: 14%;">Mitigação</th>
          <th style="width: 13%;">Responsáveis</th>
        </tr>
      </thead>
      <tbody>
        @foreach($painel['riscos'] as $r)
          <tr>
            <td class="center"><strong>{{ $r['codigo'] }}</strong></td>
            <td>{{ $r['titulo'] }}</td>
            <td class="center">{{ $r['relevancia_label'] }}</td>
            <td class="center">{{ $r['atuacao_label'] }}</td>
            <td class="center">{{ $r['probabilidade'] }}×{{ $r['impacto'] }} ({{ $r['probabilidade'] * $r['impacto'] }})</td>
            <td class="center"><strong>{{ $r['nivel_inerente_label'] }}</strong></td>
            <td class="center">
              @if(!empty($r['grau_mitigacao']))
                <strong>{{ $r['grau_mitigacao'] }}</strong>
                <div class="detalhe-tabela">{{ $r['contadores']['entregas'] + $r['contadores']['projetos'] }} ação(ões) · {{ $r['indice_mitigacao_pct'] !== null ? number_format((float)$r['indice_mitigacao_pct'], 1, ',', '.') . '%' : '—' }}</div>
              @else
                {{ $r['indice_mitigacao_pct'] !== null ? number_format((float)$r['indice_mitigacao_pct'], 1, ',', '.') . '%' : '—' }}
              @endif
            </td>
            <td class="center">{{ $r['responsaveis_siglas'] ?: '—' }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
    <div class="fonte-tabela">{{ $fonteRodape }}</div>
  @else
    <p class="nota-padrao">Nenhum risco institucional cadastrado para os filtros selecionados.</p>
  @endif

  {{-- ================= CAPÍTULO 04 ================= --}}
  @php $cap4 = $capitulos[3]; @endphp
  <div class="divisoria" data-no-num="1" data-divisoria-bg="1" data-toc-id="{{ $cap4['id'] }}">
    <table class="divisoria-tabela">
      <tr>
        <td class="divisoria-topo">
          <div class="divisoria-entidade">{{ $orgaoComSigla }}</div>
          <div class="divisoria-rotulo">{{ $cap4['rotulo'] }}</div>
          <div class="divisoria-fio"></div>
        </td>
      </tr>
      <tr>
        <td class="divisoria-centro">
          <div class="divisoria-titulo">{{ $cap4['codigo'] }} {{ mb_strtoupper($cap4['titulo'], 'UTF-8') }}</div>
          <div class="divisoria-roteiro">
            <div class="divisoria-roteiro-label">SEÇÕES DO CAPÍTULO</div>
            @foreach($cap4['subsecoes'] as $sub)
              <div class="divisoria-roteiro-item">{{ $sub['codigo'] }} {{ $sub['titulo'] }}</div>
            @endforeach
          </div>
        </td>
      </tr>
      <tr>
        <td class="divisoria-rodape">{{ $tituloDocumento }} — {{ $subtituloCapa }}</td>
      </tr>
    </table>
  </div>

  <h2 class="abnt-sec2 primeira" data-toc-id="sec-4-1">4.1 Ações de Tratamento e Mitigação</h2>
  @if(!empty($cronograma['acoes_tratamento']))
    @php $quadroNum++; @endphp
    <div class="legenda-tabela">Quadro {{ $quadroNum }} – Ações de tratamento, entregas setoriais, projetos e providências sugeridas</div>
    <table class="abnt-quadro">
      <thead>
        <tr>
          <th style="width: 7%;">Risco</th>
          <th style="width: 15%;">Instrumento</th>
          <th>Ação de Tratamento / Mitigação</th>
          <th style="width: 12%;">Unidade</th>
          <th style="width: 11%;">Prazo</th>
          <th class="num" style="width: 15%;">Situação Real</th>
        </tr>
      </thead>
      <tbody>
        @foreach($cronograma['acoes_tratamento'] as $ac)
          <tr>
            <td class="center"><strong>{{ $ac['risco_codigo'] }}</strong></td>
            <td class="center">{{ $ac['tipo'] }}</td>
            <td>{{ $ac['titulo'] }}</td>
            <td class="center">{{ $ac['responsavel'] }}</td>
            <td class="center">{{ $ac['prazo'] }}</td>
            <td class="center">{{ $ac['progresso'] !== '-' ? ($ac['progresso'] . ' · ') : '' }}{{ $ac['situacao'] }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
    <div class="fonte-tabela">{{ $fonteRodape }}</div>
  @else
    <p class="nota-padrao">Nenhuma entrega setorial, projeto estruturante ou providência de tratamento vinculada ao escopo.</p>
  @endif

  <h2 class="abnt-sec2" data-toc-id="sec-4-2">4.2 Agenda de Revisões Periódicas</h2>
  @if(!empty($cronograma['agenda_revisoes']))
    @php $tabelaNum++; @endphp
    <div class="legenda-tabela">Tabela {{ $tabelaNum }} – Agenda de revisões periódicas da carteira de riscos</div>
    <table class="abnt-tabela">
      <thead>
        <tr>
          <th style="width: 8%;">Risco</th>
          <th>Evento de Risco</th>
          <th style="width: 12%;">Unidade</th>
          <th style="width: 10%;">Nível</th>
          <th style="width: 14%;">Próx. Revisão</th>
          <th style="width: 16%;">Situação</th>
        </tr>
      </thead>
      <tbody>
        @foreach($cronograma['agenda_revisoes'] as $rev)
          <tr>
            <td class="center"><strong>{{ $rev['risco_codigo'] }}</strong></td>
            <td>{{ $rev['risco_titulo'] }}</td>
            <td class="center">{{ $rev['unidade'] }}</td>
            <td class="center">{{ $rev['nivel_inerente'] }}</td>
            <td class="center">{{ $rev['proxima_revisao'] }}</td>
            <td class="center">{{ $rev['situacao'] }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
    <div class="fonte-tabela">{{ $fonteRodape }}</div>
  @else
    <p class="nota-padrao">Nenhuma revisão periódica pendente ou agendada no escopo.</p>
  @endif

  {{-- ================= CAPÍTULO 05 ================= --}}
  @php $cap5 = $capitulos[4]; @endphp
  <div class="divisoria" data-no-num="1" data-divisoria-bg="1" data-toc-id="{{ $cap5['id'] }}">
    <table class="divisoria-tabela">
      <tr>
        <td class="divisoria-topo">
          <div class="divisoria-entidade">{{ $orgaoComSigla }}</div>
          <div class="divisoria-rotulo">{{ $cap5['rotulo'] }}</div>
          <div class="divisoria-fio"></div>
        </td>
      </tr>
      <tr>
        <td class="divisoria-centro">
          <div class="divisoria-titulo">{{ $cap5['codigo'] }} {{ mb_strtoupper($cap5['titulo'], 'UTF-8') }}</div>
          <div class="divisoria-roteiro">
            <div class="divisoria-roteiro-label">SEÇÕES DO CAPÍTULO</div>
            @foreach($cap5['subsecoes'] as $sub)
              <div class="divisoria-roteiro-item">{{ $sub['codigo'] }} {{ $sub['titulo'] }}</div>
            @endforeach
          </div>
        </td>
      </tr>
      <tr>
        <td class="divisoria-rodape">{{ $tituloDocumento }} — {{ $subtituloCapa }}</td>
      </tr>
    </table>
  </div>

  <h2 class="abnt-sec2 primeira" data-toc-id="sec-5-1">5.1 Detalhamento Analítico dos Riscos Institucionais</h2>
  @if(count($painel['riscos']) > 0)
    @foreach($painel['riscos'] as $r)
      <div class="ficha-risco">
        <div class="ficha-risco-titulo">{{ $r['codigo'] }} – {{ $r['titulo'] }}</div>
        <p class="abnt-sem-recuo"><strong>Descrição do evento:</strong> {{ $r['descricao_evento'] }}</p>

        <table class="abnt-quadro" style="margin-bottom: 5pt;">
          <tbody>
            <tr>
              <th style="width: 14%;">Relevância</th>
              <td style="width: 19%;">{{ $r['relevancia_label'] }}</td>
              <th style="width: 14%;">Atuação</th>
              <td style="width: 19%;">{{ $r['atuacao_label'] }}</td>
              <th style="width: 14%;">Prob. × Imp.</th>
              <td style="width: 20%;">P{{ $r['probabilidade'] }} × I{{ $r['impacto'] }} (Score {{ $r['probabilidade'] * $r['impacto'] }})</td>
            </tr>
            <tr>
              <th>Nível Inerente</th>
              <td class="center"><strong>{{ $r['nivel_inerente_label'] }}</strong></td>
              <th>Nível Residual</th>
              <td class="center">{{ $r['nivel_residual_label'] }}</td>
              <th>Mitigação / Status</th>
              <td class="center">
                @if(!empty($r['grau_mitigacao']))<strong>{{ $r['grau_mitigacao'] }}</strong> · @endif{{ $r['status_label'] }}@if($r['indice_mitigacao_pct'] !== null) · {{ number_format((float)$r['indice_mitigacao_pct'], 1, ',', '.') }}%@endif
              </td>
            </tr>
            @if(!empty($r['responsaveis_siglas']))
              <tr>
                <th>Responsáveis</th>
                <td colspan="5">{{ $r['responsaveis_siglas'] }}</td>
              </tr>
            @endif
          </tbody>
        </table>

        @if(!empty($r['alertas_dinamicos']['possui_alerta_gatilho']))
          <div class="alerta-box">
            <strong>Alertas Dinâmicos Ativos:</strong>
            {{ $r['alertas_dinamicos']['qtd_entregas_atrasadas'] }} entrega(s) vencida(s) ·
            {{ $r['alertas_dinamicos']['qtd_repactuacoes_pendentes'] }} repactuação(ões) pendente(s).
          </div>
        @endif

        @if(!empty($r['objetivos']))
          <div class="ficha-sub-label">Objetivos e KRs Estratégicos Vinculados</div>
          <ul class="abnt-lista">
            @foreach($r['objetivos'] as $ob)
              <li><strong>{{ $ob['tipo_vinculo_label'] }}:</strong> {{ $ob['nome'] }}@if($ob['eixo_nome']) ({{ $ob['eixo_nome'] }})@endif</li>
            @endforeach
          </ul>
        @endif

        @if(!empty($r['entregas']))
          <div class="ficha-sub-label">Ações Setoriais Vinculadas (Planos de Ação)</div>
          <ul class="abnt-lista">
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
          <div class="ficha-sub-label">Projetos Estruturantes Vinculados</div>
          <ul class="abnt-lista">
            @foreach($r['projetos'] as $pr)
              <li><strong>{{ $pr['nome'] }}</strong> ({{ $pr['papel_label'] }}) — Progresso: {{ number_format((float)$pr['progresso'], 1, ',', '.') }}%</li>
            @endforeach
          </ul>
        @endif

        @if(!empty($r['fatores']))
          <div class="ficha-sub-label">Fatores / Causas</div>
          <ul class="abnt-lista">
            @foreach($r['fatores'] as $f)
              <li><strong>{{ $f['tipo_label'] }} – {{ $f['titulo'] }}</strong>@if($f['descricao']): {{ $f['descricao'] }}@endif</li>
            @endforeach
          </ul>
        @endif

        @if(!empty($r['consequencias']))
          <div class="ficha-sub-label">Consequências Potenciais</div>
          <ul class="abnt-lista">
            @foreach($r['consequencias'] as $c)
              <li><strong>{{ $c['dimensao_label'] }} ({{ $c['severidade'] }}) – {{ $c['titulo'] }}</strong>@if($c['descricao']): {{ $c['descricao'] }}@endif</li>
            @endforeach
          </ul>
        @endif

        @if(!empty($r['medidas_adotadas']))
          <div class="ficha-sub-label">Medidas Adotadas / Em Andamento</div>
          <ul class="abnt-lista">
            @foreach($r['medidas_adotadas'] as $m)
              @php $mf = GestaoRiscosPdfExporter::formatarMedidaTexto($m); @endphp
              <li>@if($mf['categoria'] !== '')<strong>{{ $mf['categoria'] }}:</strong> @endif<strong>{{ $mf['titulo'] }}</strong>@if($mf['descricao'] !== '') — {{ $mf['descricao'] }}@endif</li>
            @endforeach
          </ul>
        @endif

        @if(!empty($r['providencias_sugeridas']))
          <div class="ficha-sub-label">Providências Sugeridas (O que pode ser feito)</div>
          <ul class="abnt-lista">
            @foreach($r['providencias_sugeridas'] as $p)
              @php $pf = GestaoRiscosPdfExporter::formatarMedidaTexto($p); @endphp
              <li>@if($pf['categoria'] !== '')<strong>{{ $pf['categoria'] }}:</strong> @endif<strong>{{ $pf['titulo'] }}</strong>@if($pf['descricao'] !== '') — {{ $pf['descricao'] }}@endif</li>
            @endforeach
          </ul>
        @endif

        @if(!empty($r['contingencias']))
          <div class="ficha-sub-label">Planos de Contingência</div>
          <ul class="abnt-lista">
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
    <p class="nota-padrao">Nenhum risco institucional cadastrado para os filtros selecionados.</p>
  @endif

</body>
</html>
