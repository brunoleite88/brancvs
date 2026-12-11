import { ChangeDetectionStrategy, Component } from '@angular/core';
import { KpisEstrategicosPanelComponent } from './kpis-estrategicos-panel.component';

@Component({
  selector: 'app-planejamento-kpis-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [KpisEstrategicosPanelComponent],
  template: `<app-kpis-estrategicos-panel [modoEmbutido]="false" />`,
})
export class PlanejamentoKpisPage {}
