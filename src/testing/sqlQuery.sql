 SELECT orderCount, elements.id, elements.canonicalId, elements.fieldLayoutId, elements.uid, elements.enabled, elements.archived, elements.dateLastMerged, elements.dateCreated, elements.dateUpdated, elements_sites.id AS siteSettingsId, elements_sites.slug, elements_sites.siteId, elements_sites.uri, elements_sites.enabled AS enabledForSite, entries.sectionId, entries.typeId, entries.authorId, entries.postDate, entries.expiryDate, content.id AS contentId, content.title, content.field_calendarSelector_obupavvf, content.field_cartData_thtmiysm, content.field_categoryDescription_smesfarn, content.field_emailFooter_bypzrzfo, content.field_eventDescription_bnqdvrto, content.field_excerpt_fezynhko, content.field_faqIcon_ldstejwt, content.field_manufacturer_rtsdilzn, content.field_modelNumberAdditional_wlpxvrdn, content.field_modelNumber_vrfkvxwt, content.field_orderConfirmationNote_nhuqvgvb, content.field_orderSearchName_cvzldojt, content.field_postContent_mgnfezhz, content.field_productCategoryDescription_oyaeerhx, content.field_productDescription_gwprrufa, content.field_productId_wmyclprb, content.field_productSearchFilters_akunpjzz, content.field_quantity_chcrxxiy, content.field_registrationLimit_nrxwclal, content.field_registrationLink_vwenhppa, content.field_restrictedMessage_oapuhzvh, content.field_seo_kqjprryr, content.field_socialLinkSelector_fdrkigqg, content.field_specifications_abfquyqn, content.field_syncProductPrice_kbslgmgb, content.field_titleOverride_qguwkcrw, content.field_topicIcon_zwsrglbn, content.field_useHeroSection_rtqehklj, content.field_warehouseId_nzzmapdi
 FROM (
    SELECT COUNT(li.orderId) AS orderCount, elements.id AS elementsId, elements_sites.id AS elementsSitesId, content.id AS contentId
    FROM mid_city.elements elements
    INNER JOIN mid_city.entries entries
        ON entries.id = elements.id
    INNER JOIN mid_city.elements_sites elements_sites
        ON elements_sites.elementId = elements.id
    INNER JOIN mid_city.content content
        ON content.elementId = elements.id
    LEFT JOIN mid_city.commerce_lineitems li
        ON li.itemId = entries.id
    WHERE (entries.sectionId=2)
    AND (elements.archived=FALSE)
    AND (
        ((elements.enabled=TRUE)
        AND (elements_sites.enabled=TRUE))
        AND (entries.postDate <= '2023-07-26 15:29:59')
        AND (
            (entries.expiryDate IS NULL)
            OR (entries.expiryDate > '2023-07-26 15:29:59')
        )
    )
    AND (elements.dateDeleted IS NULL)
    AND (
        (elements.id IN (
            SELECT sources2.targetId
            FROM mid_city.relations sources2
            WHERE (sources2.sourceId=8043)
            AND (
                (sources2.sourceSiteId IS NULL)
                OR (sources2.sourceSiteId=1)
            )
        ))
        OR (elements.id IN (
            SELECT targets2.sourceId
            FROM mid_city.relations targets2
            WHERE (targets2.targetId=8043)
            AND (
                (targets2.sourceSiteId IS NULL)
                OR (targets2.sourceSiteId=1)
            )
        ))
    )
    AND (elements.draftId IS NULL)
    AND (elements.revisionId IS NULL)
    ORDER BY orderCount DESC
    LIMIT 12
)
subquery
    INNER JOIN mid_city.elements elements ON elements.id = subquery.elementsId
    INNER JOIN mid_city.elements_sites elements_sites ON elements_sites.id = subquery.elementsSitesId
    INNER JOIN mid_city.entries entries ON entries.id = subquery.elementsId
    INNER JOIN mid_city.content content ON content.id = subquery.contentId
    LEFT JOIN mid_city.commerce_lineitems li ON li.itemId = entries.id
    GROUP BY entries.id
    ORDER BY orderCount DESC



-- THIS WORKS
SELECT orderCount, elements.id, elements.canonicalId, elements.fieldLayoutId, elements.uid, elements.enabled, elements.archived, elements.dateLastMerged, elements.dateCreated, elements.dateUpdated, elements_sites.id AS siteSettingsId, elements_sites.slug, elements_sites.siteId, elements_sites.uri, elements_sites.enabled AS enabledForSite, entries.sectionId, entries.typeId, entries.authorId, entries.postDate, entries.expiryDate, content.id AS contentId, content.title, content.field_calendarSelector_obupavvf, content.field_cartData_thtmiysm, content.field_categoryDescription_smesfarn, content.field_emailFooter_bypzrzfo, content.field_eventDescription_bnqdvrto, content.field_excerpt_fezynhko, content.field_faqIcon_ldstejwt, content.field_manufacturer_rtsdilzn, content.field_modelNumberAdditional_wlpxvrdn, content.field_modelNumber_vrfkvxwt, content.field_orderConfirmationNote_nhuqvgvb, content.field_orderSearchName_cvzldojt, content.field_postContent_mgnfezhz, content.field_productCategoryDescription_oyaeerhx, content.field_productDescription_gwprrufa, content.field_productId_wmyclprb, content.field_productSearchFilters_akunpjzz, content.field_quantity_chcrxxiy, content.field_registrationLimit_nrxwclal, content.field_registrationLink_vwenhppa, content.field_restrictedMessage_oapuhzvh, content.field_seo_kqjprryr, content.field_socialLinkSelector_fdrkigqg, content.field_specifications_abfquyqn, content.field_syncProductPrice_kbslgmgb, content.field_titleOverride_qguwkcrw, content.field_topicIcon_zwsrglbn, content.field_useHeroSection_rtqehklj, content.field_warehouseId_nzzmapdi
FROM (
    SELECT elements.id AS elementsId, elements_sites.id AS elementsSitesId, content.id AS contentId, COUNT(li.orderId) AS orderCount
    FROM mid_city.elements elements
    INNER JOIN mid_city.entries entries
        ON entries.id = elements.id
    INNER JOIN mid_city.elements_sites elements_sites
        ON elements_sites.elementId = elements.id
    INNER JOIN mid_city.content content
        ON content.elementId = elements.id
    LEFT JOIN mid_city.commerce_lineitems li
        ON li.itemId = entries.id
    WHERE (entries.sectionId=2) AND (elements.archived=FALSE) AND (((elements.enabled=TRUE) AND (elements_sites.enabled=TRUE)) AND (entries.postDate <= '2023-07-26 17:46:59') AND ((entries.expiryDate IS NULL) OR (entries.expiryDate > '2023-07-26 17:46:59'))) AND (elements.dateDeleted IS NULL) AND ((elements.id IN (SELECT sources2.targetId
    FROM mid_city.relations sources2
    WHERE (sources2.sourceId=8043) AND ((sources2.sourceSiteId IS NULL) OR (sources2.sourceSiteId=1)))) OR (elements.id IN (SELECT targets2.sourceId
    FROM mid_city.relations targets2
    WHERE (targets2.targetId=8043) AND ((targets2.sourceSiteId IS NULL) OR (targets2.sourceSiteId=1))))) AND (elements.draftId IS NULL) AND (elements.revisionId IS NULL)
    GROUP BY entries.id
)
subquery
    INNER JOIN mid_city.elements elements ON elements.id = subquery.elementsId
    INNER JOIN mid_city.elements_sites elements_sites ON elements_sites.id = subquery.elementsSitesId
    INNER JOIN mid_city.entries entries ON entries.id = subquery.elementsId
    INNER JOIN mid_city.content content ON content.id = subquery.contentId
    ORDER BY orderCount DESC


-- current query
SELECT elements.id, elements.canonicalId, elements.fieldLayoutId, elements.uid, elements.enabled, elements.archived, elements.dateLastMerged, elements.dateCreated, elements.dateUpdated, elements_sites.id AS siteSettingsId, elements_sites.slug, elements_sites.siteId, elements_sites.uri, elements_sites.enabled AS enabledForSite, entries.sectionId, entries.typeId, entries.authorId, entries.postDate, entries.expiryDate, content.id AS contentId, content.title, content.field_calendarSelector_obupavvf, content.field_cartData_thtmiysm, content.field_categoryDescription_smesfarn, content.field_emailFooter_bypzrzfo, content.field_eventDescription_bnqdvrto, content.field_excerpt_fezynhko, content.field_faqIcon_ldstejwt, content.field_manufacturer_rtsdilzn, content.field_modelNumberAdditional_wlpxvrdn, content.field_modelNumber_vrfkvxwt, content.field_orderConfirmationNote_nhuqvgvb, content.field_orderSearchName_cvzldojt, content.field_postContent_mgnfezhz, content.field_productCategoryDescription_oyaeerhx, content.field_productDescription_gwprrufa, content.field_productId_wmyclprb, content.field_productSearchFilters_akunpjzz, content.field_quantity_chcrxxiy, content.field_registrationLimit_nrxwclal, content.field_registrationLink_vwenhppa, content.field_restrictedMessage_oapuhzvh, content.field_seo_kqjprryr, content.field_socialLinkSelector_fdrkigqg, content.field_specifications_abfquyqn, content.field_syncProductPrice_kbslgmgb, content.field_titleOverride_qguwkcrw, content.field_topicIcon_zwsrglbn, content.field_useHeroSection_rtqehklj, content.field_warehouseId_nzzmapdi
    FROM (SELECT elements.id AS elementsId, elements_sites.id AS elementsSitesId, content.id AS contentId, COUNT(li.orderId) AS orderCount
    FROM elements elements
    INNER JOIN entries entries ON entries.id = elements.id
    INNER JOIN elements_sites elements_sites ON elements_sites.elementId = elements.id
    INNER JOIN content content ON content.elementId = elements.id
    LEFT JOIN commerce_lineitems li ON li.itemId = entries.id
    WHERE (entries.sectionId=2) AND (elements.archived=FALSE) AND (((elements.enabled=TRUE) AND (elements_sites.enabled=TRUE)) AND (entries.postDate <= '2023-07-26 18:05:59') AND ((entries.expiryDate IS NULL) OR (entries.expiryDate > '2023-07-26 18:05:59'))) AND (elements.dateDeleted IS NULL) AND ((elements.id IN (SELECT sources2.targetId
    FROM relations sources2
    WHERE (sources2.sourceId=8043) AND ((sources2.sourceSiteId IS NULL) OR (sources2.sourceSiteId=1)))) OR (elements.id IN (SELECT targets2.sourceId
    FROM relations targets2
    WHERE (targets2.targetId=8043) AND ((targets2.sourceSiteId IS NULL) OR (targets2.sourceSiteId=1))))) AND (elements.draftId IS NULL) AND (elements.revisionId IS NULL)
    GROUP BY entries.id
    ORDER BY entries.postDate DESC
    LIMIT 12
) subquery
    INNER JOIN elements elements ON elements.id = subquery.elementsId
    INNER JOIN elements_sites elements_sites ON elements_sites.id = subquery.elementsSitesId
    INNER JOIN entries entries ON entries.id = subquery.elementsId
    INNER JOIN content content ON content.id = subquery.contentId
    ORDER BY orderCount DESC





SELECT *
FROM mid_city.searchindex
    WHERE (
        MATCH(keywords) AGAINST('+black* +pipe*' IN BOOLEAN MODE)
    )
    AND (
        elementId IN (
            SELECT elements.id
            FROM (
                SELECT elements.id AS elementsId, elements_sites.id AS elementsSitesId, content.id AS contentId
                FROM mid_city.elements elements
                    INNER JOIN mid_city.entries entries ON entries.id = elements.id
                    INNER JOIN mid_city.elements_sites elements_sites ON elements_sites.elementId = elements.id
                    INNER JOIN mid_city.content content ON content.elementId = elements.id
                        WHERE (entries.sectionId=2)
                        AND (
							((elements.enabled=TRUE) AND (elements_sites.enabled=TRUE))
                            AND (entries.postDate <= '2023-08-25 01:49:59')
                            AND (
								(entries.expiryDate IS NULL)
                                OR (entries.expiryDate > '2023-08-25 01:49:59')
							)
						)
                        AND (elements.archived=FALSE)
                        AND (elements.dateDeleted IS NULL)
                        AND (elements.draftId IS NULL)
                        AND (elements.revisionId IS NULL)
				ORDER BY entries.postDate DESC
			) subquery
                INNER JOIN mid_city.elements elements ON elements.id = subquery.elementsId
                INNER JOIN mid_city.elements_sites elements_sites ON elements_sites.id = subquery.elementsSitesId
                INNER JOIN mid_city.entries entries ON entries.id = subquery.elementsId
                INNER JOIN mid_city.content content ON content.id = subquery.contentId
			ORDER BY CASE WHEN content.field_titleOverride_qguwkcrw IS NOT NULL THEN content.field_titleOverride_qguwkcrw ELSE content.title END
		)
	)
AND (siteId=1)



-- Test product search "relatedTo" - deprecated this to search by specific field

SELECT elements.id
FROM (
    SELECT elements.id AS elementsId, elements_sites.id AS elementsSitesId, content.id AS contentId
    FROM mid_city.elements elements
    INNER JOIN mid_city.entries entries ON entries.id = elements.id
    INNER JOIN mid_city.elements_sites elements_sites ON elements_sites.elementId = elements.id
    INNER JOIN mid_city.content content ON content.elementId = elements.id
    WHERE (entries.sectionId=2)
    AND (
        ((elements.enabled=TRUE) AND (elements_sites.enabled=TRUE))
        AND (entries.postDate <= '2024-04-30 19:00:59')
        AND ((entries.expiryDate IS NULL) OR (entries.expiryDate > '2024-04-30 19:00:59'))
    )
    AND (elements.archived=FALSE)
    AND (elements.dateDeleted IS NULL)
    AND (
        (elements.id IN (
            SELECT sources1.targetId
            FROM mid_city.relations sources1
            WHERE (sources1.sourceId=2157097) AND ((sources1.sourceSiteId IS NULL) OR (sources1.sourceSiteId=1))
        ))
        OR (elements.id IN (
            SELECT targets1.sourceId
            FROM mid_city.relations targets1
            WHERE (targets1.targetId=2157097) AND ((targets1.sourceSiteId IS NULL) OR (targets1.sourceSiteId=1))
        ))
    )
    AND (elements.draftId IS NULL) AND (elements.revisionId IS NULL)
    ORDER BY entries.postDate DESC, elements.id DESC
) subquery
INNER JOIN mid_city.elements elements ON elements.id = subquery.elementsId
INNER JOIN mid_city.elements_sites elements_sites ON elements_sites.id = subquery.elementsSitesId
INNER JOIN mid_city.entries entries ON entries.id = subquery.elementsId
INNER JOIN mid_city.content content ON content.id = subquery.contentId
ORDER BY entries.postDate DESC, elements.id DESC