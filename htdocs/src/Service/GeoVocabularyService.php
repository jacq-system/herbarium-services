<?php

declare(strict_types=1);

namespace App\Service;

use JACQ\Exception\DataInconsistencyException;
use JACQ\Repository\Herbarinput\CountryRepository;
use JACQ\Repository\Herbarinput\ProvinceRepository;

/**
 * Read only access to the countries and the provinces of the JACQ database.
 *
 * The data sources are `herbarinput.tbl_geo_nation` (countries) and
 * `herbarinput.tbl_geo_province` (provinces, linked to a country by `nationID`).
 * Every record keeps its database ID, names are never collapsed: neither country
 * nor province names are unique.
 *
 * The canonical name of a country is its English name (`nation_engl`), the
 * canonical name of a province is `provinz`; translated names, local names and
 * codes are additional fields and no identifiers.
 *
 * All lists are ordered by the query of the repository: by name, with the ID as
 * tie breaker. Every read is a plain SELECT, so that it stays on a replica.
 * Failures of the database layer are not handled here, the controller reports
 * them.
 */
class GeoVocabularyService
{
    /**
     * Number of offending records named in the message of an inconsistency error.
     */
    private const int ReportedInconsistencies = 20;

    public function __construct(
        protected readonly CountryRepository $countryRepository,
        protected readonly ProvinceRepository $provinceRepository,
    ) {}

    /**
     * Complete snapshot: every country together with its provinces, countries
     * without provinces having an empty list.
     *
     * A transaction is not used on purpose: this service reads from a replica
     * only and `PrimaryReadReplicaConnection::beginTransaction()` connects to the
     * primary instead. The provinces are read before the countries, so that data
     * arriving in between cannot fake a province without a country - a newly
     * created country is published with an empty list of provinces until the
     * replica has caught up.
     *
     * @return list<array{id:int,name:?string,nameGerman:?string,isoAlpha2:?string,provinces:list<array{id:int,countryId:?int,name:?string,localName:?string,code:?string}>}>
     */
    public function getVocabularies(): array
    {
        $provinces = $this->provinceRepository->getPublicAll();
        $countries = $this->getNations();
        [$orphans, $provincesByCountry] = $this->groupProvinces($provinces, $countries);

        if ([] !== $orphans) {
            // a replica can lag behind, so a country may simply have been invisible
            // in this moment - a second read tells that apart from real damage
            $countries = $this->getNations();
            [$orphans, $provincesByCountry] = $this->groupProvinces($provinces, $countries);
        }

        // an orphaned province must not be omitted silently
        if ([] !== $orphans) {
            throw new DataInconsistencyException(sprintf(
                '%d provinces do not refer to a known country (first IDs: %s).',
                count($orphans),
                implode(', ', array_slice($orphans, 0, self::ReportedInconsistencies))
            ));
        }

        // the provinces keep the order of the query, also within a country
        $vocabularies = [];
        foreach ($countries as $country) {
            $vocabularies[] = [
                'id' => $country['id'],
                'name' => $country['name'],
                'nameGerman' => $country['nameGerman'],
                'isoAlpha2' => $country['isoAlpha2'],
                'provinces' => $provincesByCountry[$country['id']] ?? [],
            ];
        }

        return $vocabularies;
    }

    /**
     * All countries, countries without provinces included.
     *
     * @return list<array{id:int,name:?string,nameGerman:?string,isoAlpha2:?string}>
     */
    public function getNations(): array
    {
        return $this->countryRepository->getPublicAll();
    }

    /**
     * One country or null, if it does not exist.
     *
     * @return null|array{id:int,name:?string,nameGerman:?string,isoAlpha2:?string}
     */
    public function getNation(int $nationId): ?array
    {
        return $this->countryRepository->getPublicById($nationId);
    }

    /**
     * Existence check, without the data of the country itself.
     */
    public function hasNation(int $nationId): bool
    {
        return null !== $this->getNation($nationId);
    }

    /**
     * All provinces of a country, a country without provinces gives an empty list.
     *
     * @return list<array{id:int,countryId:?int,name:?string,localName:?string,code:?string}>
     */
    public function getProvinces(int $nationId): array
    {
        return $this->provinceRepository->getPublicByCountry($nationId);
    }

    /**
     * One province or null, if it does not exist.
     *
     * @return array{id:int,countryId:int,name:?string,localName:?string,code:?string}
     */
    public function getProvince(int $provinceId): ?array
    {
        $province = $this->provinceRepository->getPublicById($provinceId);

        if (null === $province) {
            return null;
        }

        if (null === $province['countryId']) {
            throw new DataInconsistencyException(sprintf('Province %d does not refer to a country.', $provinceId));
        }

        return $province;
    }

    /**
     * Groups the provinces by their country and collects the provinces without a
     * usable reference to a country.
     *
     * @param list<array{id:int,countryId:?int,name:?string,localName:?string,code:?string}> $provinces
     * @param list<array{id:int,name:?string,nameGerman:?string,isoAlpha2:?string}>          $countries
     *
     * @return array{0: list<int>, 1: array<int, list<array{id:int,countryId:?int,name:?string,localName:?string,code:?string}>}}
     */
    private function groupProvinces(array $provinces, array $countries): array
    {
        $countryIds = [];
        foreach ($countries as $country) {
            $countryIds[$country['id']] = true;
        }

        $provincesByCountry = [];
        $orphans = [];
        foreach ($provinces as $province) {
            $countryId = $province['countryId'];

            if (null === $countryId || !isset($countryIds[$countryId])) {
                $orphans[] = $province['id'];

                continue;
            }

            $provincesByCountry[$countryId][] = $province;
        }

        return [$orphans, $provincesByCountry];
    }
}
