<?php

namespace Trinos\PostcodeNL\Plugin;

use Hyva\Checkout\Model\Form\EntityFormInterface;

class SortFormContextElements
{
    /**
     * Since Hyvä Checkout 1.3.15 form fields live in context()->elements(), but
     * AbstractEntityForm::sort() only sorts the deprecated $elements array. Because the
     * context order wins when both are merged, the sort order of the address fields
     * (e.g. street.0 before street.1) is no longer applied. Sort the context elements too.
     *
     * On older Hyvä Checkout versions context() does not exist and sort() already covers
     * all fields, so this is a no-op there.
     *
     * @param EntityFormInterface $subject
     * @param EntityFormInterface $result
     * @return EntityFormInterface
     */
    public function afterSort(EntityFormInterface $subject, EntityFormInterface $result): EntityFormInterface
    {
        if (method_exists($result, 'context')) {
            $result->context()->elements()->sort();
        }

        return $result;
    }
}
