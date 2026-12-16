<?php
declare(strict_types=1);

use Migrations\AbstractMigration;

class CreateQueuedLineMessages extends AbstractMigration
{
    /**
     * Skips creation when the table already exists, so apps that had this table before adopting the
     * plugin (same name and columns) can run the migration safely.
     */
    public function change(): void
    {
        if ($this->hasTable('queued_line_messages')) {
            return;
        }

        $this->table('queued_line_messages')
            ->addColumn('group_id', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('alt_text', 'string', ['limit' => 400, 'null' => true, 'default' => null])
            ->addColumn('contents', 'text', ['limit' => 4294967295, 'null' => false])
            ->addColumn('sent', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addIndex(['sent', 'group_id'], ['name' => 'idx_queued_line_messages_sent_group'])
            ->create();
    }
}
