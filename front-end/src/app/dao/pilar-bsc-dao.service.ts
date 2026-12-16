import { Injectable, Injector } from '@angular/core';
import { PilarBsc } from '../models/pilar-bsc.model';
import { DaoBaseService } from './dao-base.service';

@Injectable({
  providedIn: 'root'
})
export class PilarBscDaoService extends DaoBaseService<PilarBsc> {

  constructor(protected injector: Injector) {
    super("PilarBsc", injector);
    this.inputSearchConfig.searchFields = ["nome", "codigo"];
  }
}
