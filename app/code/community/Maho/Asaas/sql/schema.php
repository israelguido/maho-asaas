<?php

declare(strict_types=1);

use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;

return function (Schema $schema): void {
    $table = $schema->createTable('maho_asaas_card_attempt');
    $table->addColumn('id', Types::BIGINT, ['unsigned' => true, 'autoincrement' => true]);
    $table->addColumn('identity_hash', Types::STRING, ['length' => 64]);
    $table->addColumn('attempted_at', Types::INTEGER, ['unsigned' => true]);
    $table->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create());
    $table->addIndex(['identity_hash', 'attempted_at']);
    $table->addIndex(['attempted_at']);
    $table->setComment('Asaas card tokenization rate limits');
};
