<?php

namespace Trinos\PostcodeNL\Model\Form\EntityFormModifier;

use Hyva\Checkout\Magewire\Checkout\AddressView\MagewireAddressFormInterface as FormInterface;
use Hyva\Checkout\Model\Form\EntityFieldInterface;
use Hyva\Checkout\Model\Form\EntityFormInterface;
use Hyva\Checkout\Model\Form\EntityFormModifierInterface;

class WithWireTargetFixModifier implements EntityFormModifierInterface
{

    public function apply(EntityFormInterface $form): EntityFormInterface
    {
        // The component is untyped on purpose: Hyvä Checkout 1.x passes an AbstractMagewireAddressForm,
        // while Hyvä Checkout 3 passes an AbstractAddressForm.
        $form->registerModificationListener(
            'fixWireTarget',
            'form:build:magewire',
            function (EntityFormInterface $form, ?object $component = null): void {
                if ($component !== null) {
                    $this->fixWireTargetAttribute($component, $form);
                }
            }
        );

        return $form;
    }

    /**
     * Fix the wire:target attribute for the given component.
     * This properly sets the loading class to the fields.
     *
     * Each street row is added to the form as a field of its own. Hyvä Checkout targets it with the street
     * field (1.x) or with a trace path that does not match its wire:model (3.x), so set the wire:target to
     * the same data property path as the wire:model.
     *
     * @param object $component
     * @param EntityFormInterface $form
     * @param EntityFieldInterface|null $ancestor
     * @param EntityFieldInterface|null $root
     * @return void
     */
    public function fixWireTargetAttribute(
        object $component,
        EntityFormInterface $form,
        ?EntityFieldInterface $ancestor = null,
        ?EntityFieldInterface $root = null
    ): void {
        $dataProperty = $this->getDataProperty($component);

        // Not an address form component.
        if (!property_exists($component, $dataProperty)) {
            return;
        }

        // Grab the relatives from its ancestor if available.
        $fields = $ancestor ? $ancestor->getRelatives() : $form->getFields();
        foreach ($fields as $field) {
            $addressProperty = $dataProperty . '.' . $field->getId();

            if ($field->hasRelatives()) {
                $this->fixWireTargetAttribute($component, $form, $field, $root ?? $field);
            }
            if ($field->hasNamesakeAncestor() || $field->hasNamesakeRelatives()) {
                $addressProperty .= '.' . $field->getPosition();
            }

            $field->setAttribute('wire:target', $addressProperty);
        }
    }

    /**
     * The name of the public property the form fields are bound to, "address" for the address forms.
     * Hyvä Checkout 3 form components expose it through formDataKey().
     */
    private function getDataProperty(object $component): string
    {
        if (method_exists($component, 'formDataKey')) {
            return (string) $component->formDataKey();
        }

        return FormInterface::ADDRESS_PROPERTY;
    }
}
