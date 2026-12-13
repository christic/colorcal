<?php
namespace FreePBX\modules\Colorcal;
use FreePBX\modules\Backup as Base;

class Backup extends Base\BackupBase {
	public function runBackup($id, $transaction) {
		$this->addConfigs($this->FreePBX->Colorcal->backup());
	}
}
