@flowEntities
Feature: Basic routing functionality (match & resolve document nodes in one dimension)

  Background:
    Given using no content dimensions
    And using the following node types:
    """yaml
    'Neos.Neos:Sites':
      superTypes:
        'Neos.ContentRepository:Root': true
    'Neos.Neos:Document': {}
    'Neos.Neos:Content': {}
    'Neos.Neos:Test.Routing.Page':
      superTypes:
        'Neos.Neos:Document': true
      properties:
        uriPathSegment:
          type: string
    'Neos.Neos:Test.Routing.Content':
      superTypes:
        'Neos.Neos:Content': true
      properties:
        uriPathSegment:
          type: string
    'Neos.Neos:Test.Routing.ContentWithAnchorExpression':
      superTypes:
        'Neos.Neos:Content': true
      anchor: "${'anchor-' + node.aggregateId.value}"
      properties:
        uriPathSegment:
          type: string
    'Neos.Neos:Test.Routing.ContentWithInvalidAnchor':
      superTypes:
        'Neos.Neos:Content': true
      anchor: "${node.aggregateId.value}"
      properties:
        uriPathSegment:
          type: string
    """
    And using identifier "default", I define a content repository
    And I am in content repository "default"
    And I am user identified by "initiating-user-identifier"

    When the command CreateRootWorkspace is executed with payload:
      | Key                | Value           |
      | workspaceName      | "live"          |
      | newContentStreamId | "cs-identifier" |
    And I am in workspace "live" and dimension space point {}
    And the command CreateRootNodeAggregateWithNode is executed with payload:
      | Key             | Value                    |
      | nodeAggregateId | "lady-eleonode-rootford" |
      | nodeTypeName    | "Neos.Neos:Sites"        |

    # lady-eleonode-rootford
    #   shernode-homes
    #      sir-david-nodenborough
    #        duke-of-contentshire (content node)
    #        earl-of-contentshire (content node with anchor expression)
    #        2024-node (content node with invalid anchor)
    #        earl-o-documentbourgh
    #      nody-mc-nodeface
    #
    And the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId        | parentNodeAggregateId  | nodeTypeName                                 | initialPropertyValues                    | nodeName |
      | shernode-homes         | lady-eleonode-rootford | Neos.Neos:Test.Routing.Page                  | {"uriPathSegment": "ignore-me"}          | node1    |
      | sir-david-nodenborough | shernode-homes         | Neos.Neos:Test.Routing.Page                  | {"uriPathSegment": "david-nodenborough"} | node2    |
      | duke-of-contentshire   | sir-david-nodenborough | Neos.Neos:Test.Routing.Content               | {"uriPathSegment": "ignore-me"}          | node3    |
      | earl-of-contentshire   | sir-david-nodenborough | Neos.Neos:Test.Routing.ContentWithAnchorExpression | {"uriPathSegment": "ignore-me"}    | node4    |
      | 2024-node              | sir-david-nodenborough | Neos.Neos:Test.Routing.ContentWithInvalidAnchor | {"uriPathSegment": "ignore-me"}       | node5    |
      | earl-o-documentbourgh  | sir-david-nodenborough | Neos.Neos:Test.Routing.Page                  | {"uriPathSegment": "earl-document"}      | node6    |
      | nody-mc-nodeface       | shernode-homes         | Neos.Neos:Test.Routing.Page                  | {"uriPathSegment": "nody"}               | node7    |
    And A site exists for node name "node1"
    And the sites configuration is:
    """yaml
    Neos:
      Neos:
        sites:
          'node1':
            preset: 'default'
            uriPathSuffix: ''
            contentDimensions:
              resolver:
                factoryClassName: Neos\Neos\FrontendRouting\DimensionResolution\Resolver\NoopResolverFactory
    """

  Scenario: Match homepage URL
    When The URL "/" should match the node "shernode-homes" in dimension "{}"

  Scenario: Resolve nodes correctly from homepage
    Then the node "shernode-homes" in dimension "{}" should resolve to URL "/"
    And the node "sir-david-nodenborough" in dimension "{}" should resolve to URL "/david-nodenborough"
    And the node "earl-o-documentbourgh" in dimension "{}" should resolve to URL "/david-nodenborough/earl-document"

  Scenario: Resolve a content node to the url of its document with the node id as fragment
    When I am on URL "/david-nodenborough"
    Then the node "duke-of-contentshire" in dimension "{}" should resolve to URL "/david-nodenborough#duke-of-contentshire"

  Scenario: Resolve a content node to the url of its document with the configured anchor as fragment
    When I am on URL "/david-nodenborough"
    Then the node "earl-of-contentshire" in dimension "{}" should resolve to URL "/david-nodenborough#anchor-earl-of-contentshire"

  Scenario: Resolve a content node with an invalid anchor to the url of its document with a prefixed fragment
    When I am on URL "/david-nodenborough"
    Then the node "2024-node" in dimension "{}" should resolve to URL "/david-nodenborough#anchor-2024-node"

  Scenario: Match node lower in the tree
    When The URL "/david-nodenborough/earl-document" should match the node "earl-o-documentbourgh" in dimension "{}"

  Scenario: Resolve from node lower in the tree
    Then the node "shernode-homes" in dimension "{}" should resolve to URL "/"
    And the node "sir-david-nodenborough" in dimension "{}" should resolve to URL "/david-nodenborough"
    And the node "earl-o-documentbourgh" in dimension "{}" should resolve to URL "/david-nodenborough/earl-document"

  Scenario: Change uri path segment
    When the command SetNodeProperties is executed with payload:
      | Key                       | Value                                            |
      | nodeAggregateId           | "sir-david-nodenborough"                         |
      | originDimensionSpacePoint | {}                                               |
      | propertyValues            | {"uriPathSegment": "david-nodenborough-updated"} |
    Then the node "sir-david-nodenborough" in dimension "{}" should resolve to URL "/david-nodenborough-updated"
    And the node "earl-o-documentbourgh" in dimension "{}" should resolve to URL "/david-nodenborough-updated/earl-document"

  Scenario: Change uri path segment disables caches
    Note that its relatively hard to test that the cache is invalidated correctly,
    because one might implement it by disabling of caches only via `resetState()` which is invoked BEFORE every test essentially disabling testing for everything
    Only a new php runtime with an already setup'd cr can guarantee that the caches are flushed correctly, or your brain!

    # before changing assert previous values and have cache triggerd.
    Then the node "sir-david-nodenborough" in dimension "{}" should resolve to URL "/david-nodenborough"
    And the node "earl-o-documentbourgh" in dimension "{}" should resolve to URL "/david-nodenborough/earl-document"

    When the command SetNodeProperties is executed with payload:
      | Key                       | Value                                            |
      | nodeAggregateId           | "sir-david-nodenborough"                         |
      | originDimensionSpacePoint | {}                                               |
      | propertyValues            | {"uriPathSegment": "david-nodenborough-updated"} |
    Then the node "sir-david-nodenborough" in dimension "{}" should resolve to URL "/david-nodenborough-updated"
    And the node "earl-o-documentbourgh" in dimension "{}" should resolve to URL "/david-nodenborough-updated/earl-document"

  Scenario: Change uri path segment works multiple times (bug #4253)
    When the command SetNodeProperties is executed with payload:
      | Key                       | Value                                              |
      | nodeAggregateId           | "sir-david-nodenborough"                           |
      | originDimensionSpacePoint | {}                                                 |
      | propertyValues            | {"uriPathSegment": "david-nodenborough-updated-a"} |
    When the command SetNodeProperties is executed with payload:
      | Key                       | Value                                              |
      | nodeAggregateId           | "sir-david-nodenborough"                           |
      | originDimensionSpacePoint | {}                                                 |
      | propertyValues            | {"uriPathSegment": "david-nodenborough-updated-b"} |

    Then the node "sir-david-nodenborough" in dimension "{}" should resolve to URL "/david-nodenborough-updated-b"
    And the node "earl-o-documentbourgh" in dimension "{}" should resolve to URL "/david-nodenborough-updated-b/earl-document"

    # !!! when caches were still enabled (without calling DocumentUriPathFinder->disableCache()), the replay below will
    # show really "interesting" (non-correct) results. This was bug #4253.
    When I replay the "Neos.Neos:DocumentUriPathProjection" projection
    Then the node "sir-david-nodenborough" in dimension "{}" should resolve to URL "/david-nodenborough-updated-b"
    And the node "earl-o-documentbourgh" in dimension "{}" should resolve to URL "/david-nodenborough-updated-b/earl-document"


  Scenario: Move node upwards in the tree
    When the command MoveNodeAggregate is executed with payload:
      | Key                                 | Value                   |
      | nodeAggregateId                     | "earl-o-documentbourgh" |
      | dimensionSpacePoint                 | {}                      |
      | newParentNodeAggregateId            | "shernode-homes"        |
      | newSucceedingSiblingNodeAggregateId | null                    |
    And The URL "/earl-document" should match the node "earl-o-documentbourgh" in dimension "{}"
    And the node "earl-o-documentbourgh" in dimension "{}" should resolve to URL "/earl-document"

  Scenario: Move node downwards in the tree
    When the command MoveNodeAggregate is executed with payload:
      | Key                                 | Value                   |
      | nodeAggregateId                     | "nody-mc-nodeface"      |
      | dimensionSpacePoint                 | {}                      |
      | newParentNodeAggregateId            | "earl-o-documentbourgh" |
      | newSucceedingSiblingNodeAggregateId | null                    |
    And The URL "/david-nodenborough/earl-document/nody" should match the node "nody-mc-nodeface" in dimension "{}"
    And the node "nody-mc-nodeface" in dimension "{}" should resolve to URL "/david-nodenborough/earl-document/nody"
