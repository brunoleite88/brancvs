@php
  use App\V2\GestaoRiscos\GestaoRiscosCatalogos;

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
      ? "Plano de Contingências — {$unidadeEscopo['sigla']}"
      : 'Plano Institucional de Contingências';
  $subtituloCapa = $plEscopo
      ? "{$plEscopo['nome']} ({$plEscopo['periodo']})"
      : ($escopo['abrangencia_label'] ?? 'Escopo Institucional');

  $pc = $painel['plano_contingencias'] ?? [
      'resumo' => ['total_contingencias' => 0, 'riscos_cobertos' => 0, 'riscos_sem_contingencia' => 0, 'prontas' => 0, 'em_alerta' => 0, 'acionadas' => 0, 'executadas' => 0, 'incidentes_registrados' => 0, 'desvios_entrega_ativos' => 0],
      'matriz_acionamento' => [],
      'riscos_sem_contingencia' => [],
      'historico_incidentes' => [],
  ];
  $resPc = $pc['resumo'];
  $matrizPI = $painel['matriz_probabilidade_impacto'] ?? ['colunas' => [], 'linhas' => []];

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
            Documento oficial consolidador do Plano Institucional de Contingências da {{ $entidadeNome }}{{ $entidadeSigla !== '' ? " ({$entidadeSigla})" : '' }}, estruturando os protocolos de resposta rápida, gatilhos objetivos de acionamento, responsáveis executores, lacunas de cobertura contingencial e registro histórico de incidentes e desvios.
          </div>

          <div class="ficha-titulo">Ficha Técnica do Plano de Contingências</div>
          <table class="abnt-quadro">
            <tbody>
              <tr>
                <th style="width: 32%;">Abrangência Operacional</th>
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
              <tr>
                <th>Prontidão Contingencial</th>
                <td>
                  {{ $resPc['total_contingencias'] }} plano(s) mapeado(s) ({{ $resPc['prontas'] }} prontas · {{ $resPc['em_alerta'] }} em alerta · {{ $resPc['acionadas'] }} acionadas · {{ $resPc['executadas'] }} executadas)
                </td>
              </tr>
              <tr>
                <th>Cobertura de Riscos</th>
                <td>{{ $resPc['riscos_cobertos'] }} risco(s) coberto(s) · {{ $resPc['riscos_sem_contingencia'] }} sem contingência (lacunas) · {{ $resPc['incidentes_registrados'] }} incidente(s)</td>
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

  <h2 class="abnt-sec2 primeira" data-toc-id="sec-1-1">1.1 Síntese da Capacidade de Resposta e Prontidão</h2>
  <p class="abnt">
    Este capítulo sintetiza o estado de prontidão institucional diante da materialização potencial dos riscos mapeados, apresentando o quantitativo de planos de contingência estruturados, a cobertura da carteira ativa, os desvios operacionais monitorados e a distribuição de criticidade na matriz Probabilidade × Impacto.
  </p>

  @php $tabelaNum++; @endphp
  <div class="bloco-coeso">
    <div class="legenda-tabela">Tabela {{ $tabelaNum }} – Indicadores de prontidão e cobertura contingencial</div>
    <table class="abnt-tabela">
      <thead>
        <tr>
          <th style="width: 65%;">Indicador de Prontidão</th>
          <th class="num" style="width: 35%;">Valor Apurado</th>
        </tr>
      </thead>
      <tbody>
        <tr><td>Planos de Contingência Mapeados</td><td class="num"><strong>{{ $resPc['total_contingencias'] }}</strong></td></tr>
        <tr><td>Contingências Prontas / Em Alerta</td><td class="num">{{ $resPc['prontas'] }} / {{ $resPc['em_alerta'] }}</td></tr>
        <tr><td>Contingências Acionadas / Executadas</td><td class="num">{{ $resPc['acionadas'] }} / {{ $resPc['executadas'] }}</td></tr>
        <tr><td>Riscos Cobertos por Plano B</td><td class="num"><strong>{{ $resPc['riscos_cobertos'] }}</strong></td></tr>
        <tr><td>Riscos Ativos sem Contingência Definida (Lacunas)</td><td class="num"><strong>{{ $resPc['riscos_sem_contingencia'] }}</strong></td></tr>
        <tr><td>Incidentes Registrados / Desvios de Entrega Ativos</td><td class="num">{{ $resPc['incidentes_registrados'] }} / {{ $resPc['desvios_entrega_ativos'] }}</td></tr>
      </tbody>
    </table>
    <div class="fonte-tabela">{{ $fonteRodape }}</div>
  </div>

  <h2 class="abnt-sec2" data-toc-id="sec-1-2">1.2 Distribuição de Criticidade (Matriz Probabilidade × Impacto)</h2>
  @php $quadroNum++; @endphp
  <div class="bloco-coeso">
    <div class="legenda-tabela">Quadro {{ $quadroNum }} – Mapa de calor dos riscos no escopo (Probabilidade × Impacto 5×5)</div>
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
    <div class="fonte-tabela">{{ $fonteRodape }} Nota: tonalidade varia conforme a classificação e a concentração de riscos na célula.</div>
  </div>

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

  <h2 class="abnt-sec2 primeira" data-toc-id="sec-2-1">2.1 Protocolos, Gatilhos Objetivos e Planos B</h2>
  @if(!empty($pc['matriz_acionamento']))
    @php $quadroNum++; @endphp
    <div class="legenda-tabela">Quadro {{ $quadroNum }} – Matriz operacional de acionamento rápido de contingências</div>
    <table class="abnt-quadro">
      <thead>
        <tr>
          <th style="width: 17%;">Risco / Nível</th>
          <th style="width: 23%;">Gatilho Objetivo de Disparo</th>
          <th style="width: 28%;">Ação Contingencial (Plano B)</th>
          <th style="width: 16%;">Executor &amp; Gestor</th>
          <th style="width: 16%;">Status / Desvios</th>
        </tr>
      </thead>
      <tbody>
        @foreach($pc['matriz_acionamento'] as $item)
          <tr>
            <td>
              <strong>{{ $item['risco_codigo'] }}</strong> ({{ $item['risco_nivel'] }})<br>
              {{ $item['risco_titulo'] }}
              <div class="detalhe-tabela"><strong>Plano:</strong> {{ $item['contingencia_titulo'] }}</div>
            </td>
            <td>{{ $item['gatilho'] }}</td>
            <td>{{ $item['acao_contingencial'] }}</td>
            <td class="center">
              <strong>{{ $item['unidade_sigla'] }}</strong>
              <div class="detalhe-tabela">Gestor: {{ $item['gestor_executor'] }}</div>
            </td>
            <td class="center">
              <span class="{{ $item['status'] === 'ACIONADO' ? 'st-acionado' : ($item['status'] === 'EM_ALERTA' ? 'st-alerta' : '') }}">
                {{ $item['status_label'] }}
              </span>
              @if($item['acionado_em'])
                <div class="detalhe-tabela">Em {{ $item['acionado_em'] }}</div>
              @endif
              @if(!empty($item['observacao_acionamento']))
                <div class="detalhe-tabela">{{ $item['observacao_acionamento'] }}</div>
              @endif
              @if(!empty($item['desvios_entrega']))
                <div class="detalhe-tabela"><strong>Desvios ligados:</strong></div>
                @foreach($item['desvios_entrega'] as $dv)
                  <div class="detalhe-tabela">• {{ $dv }}</div>
                @endforeach
              @endif
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
    <div class="fonte-tabela">{{ $fonteRodape }}</div>
  @else
    <p class="nota-padrao">Nenhum plano de contingência cadastrado para os riscos do escopo selecionado.</p>
  @endif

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

  <h2 class="abnt-sec2 primeira" data-toc-id="sec-3-1">3.1 Lacunas de Cobertura (Riscos Ativos sem Plano B)</h2>
  @if(!empty($pc['riscos_sem_contingencia']))
    @php $tabelaNum++; @endphp
    <div class="legenda-tabela">Tabela {{ $tabelaNum }} – Riscos institucionais ativos sem plano de contingência definido</div>
    <table class="abnt-tabela">
      <thead>
        <tr>
          <th style="width: 9%;">Código</th>
          <th>Risco Institucional</th>
          <th style="width: 15%;">Nível / Atuação</th>
          <th style="width: 19%;">Responsáveis</th>
          <th class="num" style="width: 11%;">Desvios</th>
        </tr>
      </thead>
      <tbody>
        @foreach($pc['riscos_sem_contingencia'] as $lac)
          <tr>
            <td class="center"><strong>{{ $lac['codigo'] }}</strong></td>
            <td>{{ $lac['titulo'] }}</td>
            <td class="center">{{ $lac['nivel_inerente'] }} / {{ $lac['atuacao'] }}</td>
            <td class="center">{{ $lac['responsaveis'] }}</td>
            <td class="num">{{ $lac['desvios_ativos'] }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
    <div class="fonte-tabela">{{ $fonteRodape }}</div>
  @else
    <p class="nota-padrao">Todos os riscos ativos do escopo possuem plano de contingência definido.</p>
  @endif

  <h2 class="abnt-sec2" data-toc-id="sec-3-2">3.2 Registro de Incidentes, Repactuações e Acionamentos</h2>
  @if(!empty($pc['historico_incidentes']))
    @php $quadroNum++; @endphp
    <div class="legenda-tabela">Quadro {{ $quadroNum }} – Histórico de incidentes, repactuações e acionamentos contingenciais</div>
    <table class="abnt-quadro">
      <thead>
        <tr>
          <th style="width: 11%;">Data</th>
          <th style="width: 12%;">Origem</th>
          <th style="width: 15%;">Risco / Plano</th>
          <th>Descrição da Ocorrência</th>
          <th style="width: 24%;">Impacto Observado</th>
        </tr>
      </thead>
      <tbody>
        @foreach($pc['historico_incidentes'] as $inc)
          <tr>
            <td class="center">{{ $inc['data_ocorrencia'] }}</td>
            <td class="center">{{ $inc['origem'] }}</td>
            <td class="center">
              <strong>{{ $inc['risco_codigo'] }}</strong>
              @if($inc['contingencia_titulo'] !== '-')
                <div class="detalhe-tabela">{{ $inc['contingencia_titulo'] }}</div>
              @endif
            </td>
            <td>
              {{ $inc['descricao'] }}
              @if($inc['registrado_por'] !== '-')
                <div class="detalhe-tabela">Por: {{ $inc['registrado_por'] }}</div>
              @endif
            </td>
            <td>{{ $inc['impacto_real'] }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
    <div class="fonte-tabela">{{ $fonteRodape }}</div>
  @else
    <p class="nota-padrao">Nenhum incidente ou acionamento registrado no banco para os riscos deste escopo.</p>
  @endif

</body>
</html>
