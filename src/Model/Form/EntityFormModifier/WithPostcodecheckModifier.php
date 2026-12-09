<?php

namespace Trinos\PostcodeNL\Model\Form\EntityFormModifier;

use Hyva\Checkout\Magewire\Checkout\AddressView\MagewireAddressFormInterface;
use Hyva\Checkout\Model\Form\EntityFieldInterface;
use Hyva\Checkout\Model\Form\EntityFormInterface;
use Hyva\Checkout\Model\Form\EntityFormModifierInterface;
use Magento\Quote\Api\Data\AddressInterface;
use Trinos\PostcodeNL\Model\Config\PostcodeNL as PostcodeNLConfig;
use Trinos\PostcodeNL\Model\PostcodeManagement;

class WithPostcodecheckModifier implements EntityFormModifierInterface
{
    private const KEY_MANUAL_MODE = 'postcodenl_manual_mode';

    /**
     * Only exists in Magewire 3, which Hyvä Checkout 3 is built on.
     */
    private const MAGEWIRE_3_CLASS = 'Magewirephp\\Magewire\\MagewireServiceProvider';

    public function __construct(
        protected PostcodeManagement $postcodeManagement,
        protected PostcodeNLConfig $postcodeNLConfig,
    ) {
    }

    public function apply(EntityFormInterface $form): EntityFormInterface
    {
        $form->registerModificationListener(
            'explodeStreetRows',
            'form:build',
            [$this, 'explodeStreetRows']
        );
        $form->registerModificationListener(
            'initPostcodeCheckFields',
            'form:build',
            [$this, 'initPostcodeCheckFields']
        );

        if (!$this->postcodeNLConfig->isEnabled()) {
            return $form;
        }

        $form->registerModificationListener(
            'manualModeUpdated',
            'form:build:magewire',
            [$this, 'validatePostcode']
        );

        $form->registerModificationListener(
            'postcodenlShippingUpdated',
            'form:updated',
            [$this, 'postcodeCheck']
        );

        $form->registerModificationListener(
            'removeAutoSave',
            'form:build:magewire',
            [$this, 'removeAutoSave']
        );

        $form->registerModificationListener(
            'postcodenlCommitOnChange',
            'form:build:magewire',
            [$this, 'commitOnChange']
        );

        return $form;
    }

    public function initPostcodeCheckFields(EntityFormInterface $form): void
    {
        $country = $form->getField(AddressInterface::KEY_COUNTRY_ID)->getValue();
        $manualMode = $form->getField(self::KEY_MANUAL_MODE);
        $street = $form->getField(AddressInterface::KEY_STREET);
        $houseNumber = $street->getRelatives()[1] ?? null;
        $addition = $street->getRelatives()[2] ?? null;
        $city = $form->getField(AddressInterface::KEY_CITY);

        $houseNumber?->setAttribute('autocomplete', 'address-line2');
        $addition?->setAttribute('autocomplete', 'address-line3');

        if ($country !== 'NL' || !$this->postcodeNLConfig->isEnabled()) {
            if ($manualMode) {
                $form->removeField($manualMode);
            }
            $street->enable();
            $city->enable();
        } else {
            $this->onManualModeUpdated($form);
        }
    }

    public function validatePostcode(EntityFormInterface $form): ?array
    {
        $manualMode = $form->getField(self::KEY_MANUAL_MODE);
        if (!$manualMode || $manualMode->getValue()) {
            return null;
        }

        $countryId = $form->getField(AddressInterface::KEY_COUNTRY_ID);
        if ($countryId->getValue() !== 'NL') {
            return null;
        }

        $postcode = $form->getField(AddressInterface::KEY_POSTCODE);
        $street = $form->getField(AddressInterface::KEY_STREET);
        $housenumber = $street->getRelatives()[1] ?? null;
        $addition = $street->getRelatives()[2] ?? null;

        if (!$postcode?->getValue() || !$housenumber?->getValue()) {
            return null;
        }

        $response = json_decode($this->postcodeManagement->getPostcodeInformation(
            $postcode->getValue() ?? '',
            $housenumber?->getValue() ?? '',
            $addition?->getValue() ?? '',
        ), true);

        if (!$response || !is_array($response)) {
            return null;
        }

        if (isset($response['exception'])) {
            $manualMode->setAttribute('data-msg-magewire', $response['exception']);
            $manualMode->setAttribute('data-magewire-is-valid', '0');
            return $response;
        }

        if (isset($response['houseNumberAdditions'])
            && is_array($response['houseNumberAdditions'])
            && count($response['houseNumberAdditions']) > 1
        ) {
            // The option key should be the same as the label.
            $options = array_combine($response['houseNumberAdditions'], $response['houseNumberAdditions']);
            $addition?->setOptions($options);
            $addition?->setData(EntityFieldInterface::INPUT_ALIAS, 'select');
        }

        return $response;
    }

    public function onManualModeUpdated(EntityFormInterface $form): void
    {
        $manualMode = $form->getField(self::KEY_MANUAL_MODE);
        $postcode = $form->getField(AddressInterface::KEY_POSTCODE);
        $street = $form->getField(AddressInterface::KEY_STREET);
        $housenumber = $street->getRelatives()[1] ?? null;
        $addition = $street->getRelatives()[2] ?? null;
        $city = $form->getField(AddressInterface::KEY_CITY);

        $postcode?->setValidationRule('postcode');

        if ($manualMode && $manualMode->getValue()) {
            $street->enable();
            $city->enable();
            $addition?->unsetData('options');
        } else {
            $street->disable();
            $city->disable();
        }
    }

    /**
     * Send the postcode check fields to the server as soon as they change, so the postcode check runs.
     *
     * The component is untyped on purpose: Hyvä Checkout 1.x passes an AbstractMagewireAddressForm, while
     * Hyvä Checkout 3 passes an AbstractAddressForm.
     */
    public function commitOnChange(EntityFormInterface $form, ?object $component = null): void
    {
        if ($form->getField(AddressInterface::KEY_COUNTRY_ID)?->getValue() !== 'NL') {
            return;
        }

        $manualMode = $form->getField(self::KEY_MANUAL_MODE);
        $postcode = $form->getField(AddressInterface::KEY_POSTCODE);
        $street = $form->getField(AddressInterface::KEY_STREET);
        $housenumber = $street?->getRelatives()[1] ?? null;
        $addition = $street?->getRelatives()[2] ?? null;
        $expression = $this->getCommitExpression($component);

        foreach ([$postcode, $housenumber, $addition, $manualMode] as $field) {
            if ($field) {
                $field->setAttribute('@change.capture', $expression);
            }
        }
    }

    /**
     * Magewire 3 (Hyvä Checkout 3) has no store() method on the address form; it sends the deferred
     * wire:model updates with $commit(). On Magewire 1 (Hyvä Checkout 1.x) the address form saves through
     * store(), other components send their deferred updates with $refresh().
     */
    private function getCommitExpression(?object $component): string
    {
        if (class_exists(self::MAGEWIRE_3_CLASS)) {
            return '$wire.$commit()';
        }

        if ($component === null || $component instanceof MagewireAddressFormInterface) {
            return '$wire.store';
        }

        return '$wire.$refresh()';
    }

    public function removeAutoSave(EntityFormInterface $form): void
    {
        $manualMode = $form->getField(self::KEY_MANUAL_MODE);
        $postcode = $form->getField(AddressInterface::KEY_POSTCODE);
        $street = $form->getField(AddressInterface::KEY_STREET);
        $housenumber = $street->getRelatives()[1] ?? null;
        $addition = $street->getRelatives()[2] ?? null;

        foreach ([$postcode, $housenumber, $addition, $manualMode] as $field) {
            if ($field) {
                $field->removeAttribute('data-autosave');
            }
        }
    }

    /**
     * The component is untyped on purpose: Hyvä Checkout 3 passes an AbstractAddressForm, which does not
     * implement MagewireAddressFormInterface.
     */
    public function postcodeCheck(EntityFormInterface $form, ?object $formComponent = null): void
    {
        $manualMode = $form->getField(self::KEY_MANUAL_MODE);
        if ($manualMode && $manualMode->getValue()) {
            return;
        }

        $countryId = $form->getField(AddressInterface::KEY_COUNTRY_ID);
        if ($countryId->getValue() !== 'NL') {
            return;
        }

        $response = $this->validatePostcode($form);

        $postcode = $form->getField(AddressInterface::KEY_POSTCODE);
        $street = $form->getField(AddressInterface::KEY_STREET);
        $city = $form->getField(AddressInterface::KEY_CITY);
        $housenumber = $street->getRelatives()[1] ?? null;
        $addition = $street->getRelatives()[2] ?? null;

        if (!$response || isset($response['exception'])) {
            $street->setValue('');
            $city->setValue('');
            return;
        }

        $postcode->setValue($response['postcode'] ?? $postcode->getValue());
        $street->setValue($response['street'] ?? '');
        $city->setValue($response['city'] ?? '');
        $housenumber?->setValue($response['houseNumber'] ?? $housenumber->getValue());
        $addition?->setValue($response['houseNumberAddition'] ?? null);
    }

    public function explodeStreetRows(EntityFormInterface $form): void
    {
        $streetField = $form->getField(AddressInterface::KEY_STREET);
        foreach ($streetField->getRelatives() as $relative) {
            // Change id so the field can coexist with the original street field
            $relative->setData('id', "{$streetField->getName()}.{$relative->getPosition()}");
            $relative->unsetData(EntityFieldInterface::INPUT_ALIAS);
            $form->addField($relative);
        }
    }
}
