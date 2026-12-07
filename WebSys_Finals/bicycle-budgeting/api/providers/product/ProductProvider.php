<?php
/**
 * PHP 5.6 compatible product provider contract.
 * No provider is active until credentials/configuration are present and verified.
 */
interface ProductProvider
{
    public function getName();
    public function isAvailable();
    public function getAvailability();
    public function getFreeLimits();
    public function search(array $criteria);
}
