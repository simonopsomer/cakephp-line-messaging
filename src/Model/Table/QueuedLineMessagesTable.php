<?php
declare(strict_types=1);

namespace LineMessaging\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Holds Flex messages waiting to be delivered in batches.
 *
 * @method \LineMessaging\Model\Entity\QueuedLineMessage newEmptyEntity()
 * @method \LineMessaging\Model\Entity\QueuedLineMessage newEntity(array $data, array $options = [])
 */
class QueuedLineMessagesTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('queued_line_messages');
        $this->setPrimaryKey('id');
        $this->setEntityClass(\LineMessaging\Model\Entity\QueuedLineMessage::class);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('group_id')->maxLength('group_id', 255)->requirePresence('group_id', 'create')->notEmptyString('group_id')
            ->scalar('alt_text')->maxLength('alt_text', 400)->allowEmptyString('alt_text')
            ->scalar('contents')->requirePresence('contents', 'create')->notEmptyString('contents')
            ->boolean('sent');

        return $validator;
    }
}
