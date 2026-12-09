<?php

namespace Trinos\PostcodeNL\Plugin;

use Hyva\Checkout\Model\Form\EntityFormInterface;

class SortFormContextElements
{
    public function afterSort(EntityFormInterface $subject, EntityFormInterface $result): EntityFormInterface
    {
        if (method_exists($result, 'context')) {
            $result->context()->elements()->sort();
        }

        return $result;
    }
}
