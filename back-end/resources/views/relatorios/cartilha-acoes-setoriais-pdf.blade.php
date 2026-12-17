@php
  $entidade = $cartilha['entidade'] ?? [];
  $entidadeNome = (string) ($entidade['nome'] ?? 'Procuradoria Geral do Estado do Maranhão');
  $entidadeSigla = (string) ($entidade['sigla'] ?? 'PGE-MA');
  $orgaoUpper = mb_strtoupper($entidadeNome, 'UTF-8');
  $orgaoComSigla = $orgaoUpper . ($entidadeSigla !== '' ? " ({$entidadeSigla})" : '');
  $localUpper = mb_strtoupper((string) ($cartilha['local_emissao'] ?? $entidade['local_emissao'] ?? 'SÃO LUÍS – MA'), 'UTF-8');
  $anoEmissao = (string) ($cartilha['ano_emissao'] ?? date('Y'));
  $fonteRodape = (string) ($cartilha['fonte'] ?? ('Fonte: ' . ($entidadeSigla ?: $entidadeNome) . " / SIGMA ({$anoEmissao})."));

  $tituloDocumento = (string) ($cartilha['titulo'] ?? 'Cartilha de Ações Setoriais');
  $subtituloCapa = (string) ($cartilha['subtitulo'] ?? ($cartilha['abrangencia_label'] ?? 'Escopo Institucional'));
  $unidadeRaiz = $cartilha['unidade_raiz'] ?? null;
  $totais = $cartilha['totais'] ?? ['unidades' => 0, 'planos' => 0, 'eixos' => 0, 'metas' => 0, 'acoes' => 0, 'subacoes' => 0, 'progresso_medio' => 0];
  $metasPorEixo = $cartilha['metas_por_eixo'] ?? [];
  $unidades = $cartilha['unidades'] ?? [];
  $governanca = $cartilha['governanca_unidades'] ?? [];
  $progressoGeralFmt = number_format((float) ($totais['progresso_medio'] ?? 0), 1, ',', '.') . '%';

  $tabelaNum = 0;
  $quadroNum = 0;
  $pl = static fn (int $n, string $singular, string $plural): string => "{$n} " . ($n === 1 ? $singular : $plural);
  $krAnchor = static function (string $codigo): string {
      $slug = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($codigo))), '_');
      return $slug !== '' ? 'kr_' . $slug : '';
  };
  $krsComAcoes = [];
  foreach ($unidades as $uTmp) {
      foreach ($uTmp['planos'] ?? [] as $pTmp) {
          foreach ($pTmp['acoes'] ?? [] as $aTmp) {
              $anc = $krAnchor((string) ($aTmp['kr_codigo'] ?? ''));
              if ($anc !== '') {
                  $krsComAcoes[$anc] = true;
              }
          }
      }
  }
  $ancorasEmitidas = [];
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
          @if($unidadeRaiz)
            <div class="unidade-capa">{{ $unidadeRaiz['sigla'] }} – {{ $unidadeRaiz['nome'] }}</div>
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
            {{ $cartilha['apresentacao'] ?? '' }}
          </div>

          <div class="ficha-titulo">Ficha Técnica da Cartilha de Ações Setoriais</div>
          <table class="abnt-quadro">
            <tbody>
              <tr>
                <th style="width: 32%;">Abrangência / Escopo</th>
                <td>{{ $cartilha['abrangencia_label'] ?? 'Institucional' }}</td>
              </tr>
              @if($unidadeRaiz)
                <tr>
                  <th>Gestor Titular</th>
                  <td>{{ $unidadeRaiz['gestor'] ?? 'Gestor não designado' }}</td>
                </tr>
              @endif
              <tr>
                <th>Vigência dos Planos</th>
                <td>{{ $cartilha['periodo'] ?? 'Ciclo 2027–2030' }} ({{ $pl((int) $totais['planos'], 'plano', 'planos') }} em {{ $pl((int) $totais['unidades'], 'unidade', 'unidades') }})</td>
              </tr>
              <tr>
                <th>Síntese Quantitativa</th>
                <td>
                  {{ $pl((int) $totais['eixos'], 'eixo temático', 'eixos temáticos') }} · {{ $pl((int) $totais['metas'], 'meta pactuada', 'metas pactuadas') }} (KRs) · {{ $pl((int) $totais['acoes'], 'ação setorial', 'ações setoriais') }}
                </td>
              </tr>
              <tr>
                <th>Data e Hora de Emissão</th>
                <td>{{ $cartilha['gerado_em'] ?? '' }}</td>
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

  {{-- ================= CAPÍTULO 01 — METAS PACTUADAS ================= --}}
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

  <h2 class="abnt-sec2 primeira" data-toc-id="sec-1-1">1.1 Panorama Consolidado das Metas Pactuadas</h2>
  <p class="abnt">
    Este capítulo consolida as metas estratégicas (Resultados-Chave / KRs) formalmente vinculadas aos Planos de Ação Setorial do escopo selecionado, organizadas por Eixo Temático e Objetivo Estratégico. A visão consolidada permite aos gestores e equipes acompanhar o alinhamento entre a estratégia institucional e os compromissos operacionais da unidade.
  </p>

  @php $tabelaNum++; @endphp
  <div class="bloco-coeso">
    <div class="legenda-tabela">Tabela {{ $tabelaNum }} – Indicadores consolidados da Cartilha de Ações Setoriais</div>
    <table class="abnt-tabela">
      <thead>
        <tr>
          <th style="width: 68%;">Indicador de Monitoramento Setorial</th>
          <th class="num" style="width: 32%;">Valor Apurado</th>
        </tr>
      </thead>
      <tbody>
        <tr><td>Eixos Temáticos Estratégicos Mobilizados</td><td class="num">{{ $totais['eixos'] }}</td></tr>
        <tr><td>Metas Pactuadas (Resultados-Chave / KRs)</td><td class="num"><strong>{{ $totais['metas'] }}</strong></td></tr>
        <tr><td>Ações Setoriais Desdobradas</td><td class="num"><strong>{{ $totais['acoes'] }}</strong></td></tr>
        <tr><td>Detalhamentos Metodológicos / Subações Operacionais</td><td class="num">{{ $totais['subacoes'] }}</td></tr>
        <tr><td>Progresso Médio de Execução Apurado</td><td class="num"><strong>{{ $progressoGeralFmt }}</strong></td></tr>
      </tbody>
    </table>
    <div class="fonte-tabela">{{ $fonteRodape }}</div>
  </div>

  <h2 class="abnt-sec2" data-toc-id="sec-1-2">1.2 Detalhamento das Metas (KRs) por Eixo Temático</h2>
  @php $exibirColunaUnidades = ((int) ($totais['unidades'] ?? 0)) > 1; @endphp
  @if(!empty($metasPorEixo))
    @foreach($metasPorEixo as $eixo)
      <h3 class="abnt-sec3">{{ $eixo['nome'] }} ({{ $pl((int) $eixo['qtd_metas'], 'meta', 'metas') }} · {{ $pl((int) $eixo['qtd_acoes'], 'ação', 'ações') }})</h3>
      @php $tabelaNum++; @endphp
      <div class="legenda-tabela">Tabela {{ $tabelaNum }} – Metas pactuadas vinculadas ao {{ $eixo['nome'] }}</div>
      <table class="abnt-tabela">
        <thead>
          <tr>
            <th style="width: 13%;">Código</th>
            <th style="width: {{ $exibirColunaUnidades ? '24%' : '28%' }};">Objetivo Estratégico</th>
            <th style="width: {{ $exibirColunaUnidades ? '37%' : '44%' }};">Meta Pactuada (KR)</th>
            <th class="num" style="width: 7%;">Ações</th>
            @if($exibirColunaUnidades)
              <th style="width: 11%;">Unidades</th>
            @endif
            <th class="num" style="width: 8%;">Execução</th>
          </tr>
        </thead>
        <tbody>
          @foreach($eixo['metas'] as $meta)
            @php $metaAnchor = $krAnchor((string) ($meta['codigo'] ?? '')); @endphp
            <tr>
              <td class="center"><strong>{{ $meta['codigo'] }}</strong></td>
              <td>{{ $meta['objetivo_nome'] }}</td>
              <td>{{ $meta['nome'] }}</td>
              <td class="num">
                @if($metaAnchor !== '' && isset($krsComAcoes[$metaAnchor]))
                  <a href="#{{ $metaAnchor }}" style="color: #0F2B4C; font-weight: bold; text-decoration: underline;">{{ $meta['qtd_acoes'] }}</a>
                @else
                  {{ $meta['qtd_acoes'] }}
                @endif
              </td>
              @if($exibirColunaUnidades)
                <td class="center">{{ $meta['unidades_siglas'] }}</td>
              @endif
              <td class="num">{{ number_format((float) $meta['progresso_medio'], 1, ',', '.') }}%</td>
            </tr>
          @endforeach
        </tbody>
      </table>
      <div class="fonte-tabela">{{ $fonteRodape }}</div>
    @endforeach
  @else
    <p class="nota-padrao">Nenhuma meta pactuada encontrada para os filtros selecionados.</p>
  @endif

  {{-- ================= CAPÍTULO 02 — AÇÕES E SUBAÇÕES SUGERIDAS ================= --}}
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

  <h2 class="abnt-sec2 primeira" data-toc-id="sec-2-1">2.1 Matriz Operacional de Execução (O Quê, Como, Quando e Com Quem)</h2>
  <p class="abnt">
    Este capítulo detalha o caderno prático de execução de cada unidade, relacionando as ações setoriais, suas subações ou diretrizes metodológicas (como fazer), os prazos e marcos de cumprimento (quando fazer) e a estrutura de governança, papéis e coexecutores envolvidos (com quem fazer).
  </p>

  @if(!empty($unidades))
    @foreach($unidades as $unidade)
      @foreach($unidade['planos'] as $plano)
        <h3 class="abnt-sec3">{{ $unidade['sigla'] }} – {{ $unidade['nome'] }} · Plano #{{ $plano['numero'] }}</h3>
        <p class="nota-padrao">
          <strong>Plano:</strong> {{ $plano['nome'] }} · <strong>Vigência:</strong> {{ $plano['vigencia'] }} · <strong>Gestor Titular:</strong> {{ $unidade['gestor'] }} · <strong>Total:</strong> {{ $pl((int) $plano['qtd_acoes'], 'ação', 'ações') }}
        </p>

        @php $quadroNum++; @endphp
        <div class="legenda-tabela">Quadro {{ $quadroNum }} – Matriz operacional de ações e subações da unidade {{ $unidade['sigla'] }} (Plano #{{ $plano['numero'] }})</div>
        <table class="abnt-quadro">
          <thead>
            <tr>
              <th style="width: 9%;">Meta (KR)</th>
              <th style="width: 22%;">Ação (O Quê)</th>
              <th style="width: 40%;">Subação / Metodologia (Como)</th>
              <th style="width: 12%;">Quando (Prazo)</th>
              <th style="width: 17%;">Com Quem (Responsáveis)</th>
            </tr>
          </thead>
          <tbody>
            @foreach($plano['acoes'] as $acao)
              @php
                $acaoAnchor = $krAnchor((string) ($acao['kr_codigo'] ?? ''));
                $emitirAncora = ($acaoAnchor !== '' && !isset($ancorasEmitidas[$acaoAnchor]));
                if ($emitirAncora) {
                    $ancorasEmitidas[$acaoAnchor] = true;
                }
              @endphp
              <tr>
                <td class="center">
                  @if($emitirAncora)
                    <a name="{{ $acaoAnchor }}" id="{{ $acaoAnchor }}" style="color: inherit; text-decoration: none;"><strong>{{ $acao['kr_codigo'] }}</strong></a>
                  @else
                    <strong>{{ $acao['kr_codigo'] }}</strong>
                  @endif
                  @if(!empty($acao['pilar']))
                    <div class="detalhe-tabela">{{ $acao['pilar'] }}</div>
                  @endif
                </td>
                <td>
                  <strong>{{ $acao['acao'] }}</strong>
                  @if(!empty($acao['processo_sei']))
                    <div class="detalhe-tabela">Processo SEI: {{ $acao['processo_sei'] }}</div>
                  @endif
                </td>
                <td>
                  @if(!empty($acao['como']))
                    {{ $acao['como'] }}
                  @else
                    <span class="detalhe-tabela">Execução conforme diretriz da ação principal.</span>
                  @endif
                  @if(!empty($acao['subacoes']))
                    <ul class="abnt-lista" style="margin: 3pt 0 0 3mm; font-size: 8.5pt;">
                      @foreach($acao['subacoes'] as $sub)
                        <li>
                          <strong>{{ $sub['acao'] }}</strong>
                          @if(!empty($sub['como'])) — {{ $sub['como'] }}@endif
                          @if(!empty($sub['quando'])) ({{ $sub['quando'] }})@endif
                        </li>
                      @endforeach
                    </ul>
                  @endif
                </td>
                <td class="center">
                  {{ $acao['quando'] }}
                  @if(!empty($acao['status_execucao']))
                    <div class="detalhe-tabela">{{ $acao['status_execucao'] }}</div>
                  @endif
                </td>
                <td class="center">
                  {{ $acao['com_quem'] }}
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
        <div class="fonte-tabela">{{ $fonteRodape }}</div>
      @endforeach
    @endforeach
  @else
    <p class="nota-padrao">Nenhuma ação setorial localizada para os critérios informados.</p>
  @endif

  @if(!empty($governanca))
    @php $quadroNum++; @endphp
    <div class="{{ count($governanca) <= 3 ? 'bloco-coeso' : '' }}">
      <h2 class="abnt-sec2" data-toc-id="sec-2-2">2.2 Governança e Articulação entre Unidades</h2>
      <div class="legenda-tabela">Quadro {{ $quadroNum }} – Síntese de governança setorial, gestores titulares e unidades parceiras</div>
      <table class="abnt-quadro">
        <thead>
          <tr>
            <th style="width: 10%;">Sigla</th>
            <th style="width: 24%;">Unidade Organizacional</th>
            <th style="width: 20%;">Gestor Titular</th>
            <th class="num" style="width: 8%;">Metas</th>
            <th class="num" style="width: 8%;">Ações</th>
            <th style="width: 30%;">Principais Parceiros / Coexecutores</th>
          </tr>
        </thead>
        <tbody>
          @foreach($governanca as $g)
            <tr>
              <td class="center"><strong>{{ $g['sigla'] }}</strong></td>
              <td>{{ $g['nome'] }}</td>
              <td class="center">{{ $g['gestor'] }}</td>
              <td class="num">{{ $g['qtd_metas'] }}</td>
              <td class="num">{{ $g['qtd_acoes'] }}</td>
              <td class="center">{{ $g['coexecutores'] }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
      <div class="fonte-tabela">{{ $fonteRodape }}</div>
    </div>
  @else
    <h2 class="abnt-sec2" data-toc-id="sec-2-2">2.2 Governança e Articulação entre Unidades</h2>
    <p class="nota-padrao">Nenhuma unidade com registros de governança no escopo consultado.</p>
  @endif

  <p class="nota-padrao">{{ $cartilha['orientacao'] ?? '' }}</p>

</body>
</html>
