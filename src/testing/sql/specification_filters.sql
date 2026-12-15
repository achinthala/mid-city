-- count filters
-- count filters

SELECT spec_key, spec_value, productCount
FROM (
    SELECT elements.id AS elementsId, elements_sites.id AS elementsSitesId, content.id AS contentId, COUNT(entries.id) AS productCount, psi.attribute as spec_key, psi.value as spec_value
    FROM mid_city.elements elements
    INNER JOIN mid_city.entries entries
        ON entries.id = elements.id
    INNER JOIN mid_city.elements_sites elements_sites
        ON elements_sites.elementId = elements.id
    INNER JOIN mid_city.content content
        ON content.elementId = elements.id
    INNER JOIN mid_city.mc_product_specification_index psi
        ON psi.elementId = entries.id
    WHERE (entries.sectionId=2) AND (elements.archived=FALSE) AND (((elements.enabled=TRUE) AND (elements_sites.enabled=TRUE)) AND (entries.postDate <= '2023-07-26 17:46:59') AND ((entries.expiryDate IS NULL) OR (entries.expiryDate > '2023-07-26 17:46:59'))) AND (elements.dateDeleted IS NULL) AND ((elements.id IN (SELECT sources2.targetId
    FROM mid_city.relations sources2
    WHERE (sources2.sourceId=8043) AND ((sources2.sourceSiteId IS NULL) OR (sources2.sourceSiteId=1)))) OR (elements.id IN (SELECT targets2.sourceId
    FROM mid_city.relations targets2
    WHERE (targets2.targetId=8043) AND ((targets2.sourceSiteId IS NULL) OR (targets2.sourceSiteId=1))))) AND (elements.draftId IS NULL) AND (elements.revisionId IS NULL)
    GROUP BY psi.attribute, psi.value
)
subquery
    INNER JOIN mid_city.elements elements ON elements.id = subquery.elementsId
    INNER JOIN mid_city.elements_sites elements_sites ON elements_sites.id = subquery.elementsSitesId
    INNER JOIN mid_city.entries entries ON entries.id = subquery.elementsId
    INNER JOIN mid_city.content content ON content.id = subquery.contentId
    ORDER BY spec_key ASC, spec_value



