<?php

/*
 * This file is part of the Austral ContentBlock Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\ContentBlockBundle\Value;

/**
 * Austral Address Value.
 *
 * A postal address and its coordinates (stored in the data of the value, key "address").
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Address implements \JsonSerializable
{
  /**
   * Address constructor
   *
   * @param string|null $street
   * @param string|null $complement
   * @param string|null $postcode
   * @param string|null $city
   * @param string|null $country
   * @param float|null  $latitude
   * @param float|null  $longitude
   * @param string|null $ratio      value of the style axis "ratio" given by the field (map)
   */
  public function __construct(
    public ?string $street = null,
    public ?string $complement = null,
    public ?string $postcode = null,
    public ?string $city = null,
    public ?string $country = null,
    public ?float $latitude = null,
    public ?float $longitude = null,
    public ?string $ratio = null,
  ) {
  }

  /**
   * hasCoordinates
   *
   * @return bool
   */
  public function hasCoordinates(): bool
  {
    return null !== $this->latitude && null !== $this->longitude;
  }

  /**
   * getLines
   * Lines of the address, without the empty ones: street, complement, "postcode city", country.
   *
   * @return list<string>
   */
  public function getLines(): array
  {
    $lines = [$this->street, $this->complement, trim(($this->postcode ?? '').' '.($this->city ?? '')), $this->country];

    return array_values(array_filter($lines, static fn (?string $line): bool => null !== $line && '' !== $line));
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, string|float|null>
   */
  public function jsonSerialize(): array
  {
    return [
      'street' => $this->street,
      'complement' => $this->complement,
      'postcode' => $this->postcode,
      'city' => $this->city,
      'country' => $this->country,
      'latitude' => $this->latitude,
      'longitude' => $this->longitude,
      'ratio' => $this->ratio,
    ];
  }
}
