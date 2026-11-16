<?php

/**
 * URL code columns on core_store (loaded with every store view, no extra queries).
 *
 * @var Mage_Core_Model_Resource_Setup $this
 */
$installer = $this;
$installer->startSetup();
$connection = $installer->getConnection();
$table = $installer->getTable('core/store');
$columns = [
    'url_code' => ['type' => Varien_Db_Ddl_Table::TYPE_TEXT, 'length' => 32, 'nullable' => true,
                   'comment' => 'Store code in URLs (unique within the website); empty: the store code'],
    'url_code_omit' => ['type' => Varien_Db_Ddl_Table::TYPE_SMALLINT, 'unsigned' => true, 'nullable' => false, 'default' => 0,
                        'comment' => 'Leave the code out of URLs (one store view per website)'],
    'former_url_codes' => ['type' => Varien_Db_Ddl_Table::TYPE_TEXT, 'length' => 255, 'nullable' => true,
                           'comment' => 'Former URL codes, comma separated: permanent redirect to the current URL'],
];
foreach ($columns as $name => $definition) {
    if (!$connection->tableColumnExists($table, $name)) {
        $connection->addColumn($table, $name, $definition);
    }
}
$installer->endSetup();
