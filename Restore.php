<?php
namespace FreePBX\modules\Colorcal;
use FreePBX\modules\Backup as Base;

class Restore extends Base\RestoreBase {
	public function runRestore() {
		$this->FreePBX->Colorcal->restore($this->getConfigs());
	}
}
