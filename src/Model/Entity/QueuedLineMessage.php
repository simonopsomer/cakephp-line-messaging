<?php
declare(strict_types=1);

namespace LineMessaging\Model\Entity;

use Cake\ORM\Entity;

/**
 * @property int $id
 * @property string $group_id LINE user, group or room id.
 * @property string|null $alt_text
 * @property string $contents JSON of a Flex bubble or carousel (at most 12 bubbles).
 * @property bool $sent
 * @property \Cake\I18n\DateTime $created
 */
class QueuedLineMessage extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => true,
        'id' => false,
    ];
}
