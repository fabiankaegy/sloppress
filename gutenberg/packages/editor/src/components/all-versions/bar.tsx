import {
	Button as WCButton,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';
import { __, _n, isRTL, sprintf } from '@wordpress/i18n';
import {
	caution,
	chevronLeft,
	chevronRight,
	plus,
	reset,
} from '@wordpress/icons';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components
	Menu,
	Stack,
	Text,
} from '@wordpress/ui';
import { useState } from '@wordpress/element';
import ContentControl from './content-control';
import type { PostContent, Version, VersionGroup } from './get-versions';

const ZOOM_STEPS = [ 0.5, 0.75, 1, 1.5, 2 ];

/** Something that is broken, and where. */
export interface FoundProblem {
	id: string;
	clientId: string;
	message: string;
	versions: Version[];
}

interface BarProps {
	active: Version;
	/** Whether a change of the look only counts for this version. */
	isLocal: boolean;
	/** Chooses that, where people can. */
	onChangeLocal?: ( isLocal: boolean ) => void;
	problems: FoundProblem[];
	onShowProblem: ( problem: FoundProblem ) => void;
	/** The size that the versions have right now. 1 is their real size. */
	scale: number;
	zoom: number;
	onZoom: ( zoom: number ) => void;
	content?: PostContent & { title: string };
	/** Changes the post, for a component that shows one. */
	onChooseContent?: ( content: PostContent & { title: string } ) => void;
	/** Returns the post before or after that one. */
	getNextContent: (
		step: number
	) => ( PostContent & { title: string } ) | undefined;
	/** The rows of the options, to combine their choices. */
	optionGroups: VersionGroup[];
	onCombine: ( choices: Record< string, string > ) => void;
}

// Shows choices of several options at once.
function CombineMenu( {
	groups,
	onCombine,
}: {
	groups: VersionGroup[];
	onCombine: ( choices: Record< string, string > ) => void;
} ) {
	const [ choices, setChoices ] = useState< Record< string, string > >( {} );
	return (
		<Menu.Root onOpenChange={ () => setChoices( {} ) }>
			<Menu.Trigger
				render={
					<WCButton size="compact" icon={ plus }>
						{ __( 'Combine' ) }
					</WCButton>
				}
			/>
			<Menu.Popup>
				{ groups.map( ( { name, label, versions } ) => {
					const { option } = versions[ 0 ].choices![ 0 ];
					return (
						<Menu.RadioGroup
							key={ name }
							value={ choices[ option ] ?? '' }
							onValueChange={ ( value: string ) => {
								setChoices( { ...choices, [ option ]: value } );
							} }
						>
							<Menu.GroupLabel>{ label }</Menu.GroupLabel>
							{ versions.map( ( version ) => (
								<Menu.RadioItem
									key={ version.key }
									value={ version.choices![ 0 ].value }
									closeOnClick={ false }
								>
									<Menu.ItemLabel>
										{ version.label }
									</Menu.ItemLabel>
								</Menu.RadioItem>
							) ) }
						</Menu.RadioGroup>
					);
				} ) }
				<Menu.Separator />
				<Menu.Item
					disabled={ Object.keys( choices ).length < 2 }
					onClick={ () => onCombine( choices ) }
				>
					<Menu.ItemLabel>
						{ __( 'Show combination' ) }
					</Menu.ItemLabel>
				</Menu.Item>
			</Menu.Popup>
		</Menu.Root>
	);
}

/** Says what someone edits, and which versions a change is for. */
export default function Bar( {
	active,
	isLocal,
	onChangeLocal,
	problems,
	onShowProblem,
	scale,
	zoom,
	onZoom,
	content,
	onChooseContent,
	getNextContent,
	optionGroups,
	onCombine,
}: BarProps ) {
	const [ previousIcon, nextIcon ] = isRTL()
		? [ chevronRight, chevronLeft ]
		: [ chevronLeft, chevronRight ];
	const step = ZOOM_STEPS.indexOf( zoom );
	return (
		<Stack
			className="editor-all-versions__bar"
			align="center"
			gap="md"
			role="group"
			aria-label={ __( 'All versions' ) }
		>
			<Text variant="heading-md">
				{ sprintf(
					/* translators: %s: Name of a version of a component, such as "Tablet". */
					__( 'Editing “%s”' ),
					active.label
				) }
			</Text>
			{ onChangeLocal ? (
				<ToggleGroupControl
					className="editor-all-versions__scope"
					label={ __( 'Styles change in' ) }
					hideLabelFromVision
					isBlock
					size="__unstable-large"
					value={ isLocal ? 'here' : 'all' }
					onChange={ ( value ) => onChangeLocal( value === 'here' ) }
				>
					<ToggleGroupControlOption
						value="here"
						label={ __( 'Styles only here' ) }
					/>
					<ToggleGroupControlOption
						value="all"
						label={ __( 'All versions' ) }
					/>
				</ToggleGroupControl>
			) : (
				<Text className="editor-all-versions__detail">
					{ isLocal
						? __( 'Styles of this block only change here.' )
						: __( 'Changes are for all versions.' ) }
				</Text>
			) }
			<Stack
				className="editor-all-versions__bar-end"
				align="center"
				gap="xs"
			>
				{ /* First, so that the others stay where they are when it comes. */ }
				{ problems.length > 0 && (
					<Menu.Root modal={ false }>
						<Menu.Trigger
							render={
								<WCButton size="compact" icon={ caution }>
									{ sprintf(
										/* translators: %d: The number of problems. */
										_n(
											'%d thing to check',
											'%d things to check',
											problems.length
										),
										problems.length
									) }
								</WCButton>
							}
						/>
						<Menu.Popup
							className="editor-all-versions__problems"
							positioner={ <Menu.Positioner align="end" /> }
						>
							{ problems.map( ( problem ) => (
								<Menu.Item
									key={ problem.id }
									onClick={ () => onShowProblem( problem ) }
								>
									<Menu.ItemLabel>
										{ problem.message }
									</Menu.ItemLabel>
									<Menu.ItemDescription>
										{ problem.versions
											.map( ( { label } ) => label )
											.join( ', ' ) }
									</Menu.ItemDescription>
								</Menu.Item>
							) ) }
						</Menu.Popup>
					</Menu.Root>
				) }
				{ onChooseContent && (
					<>
						<ContentControl
							value={ content }
							onChange={ onChooseContent }
						/>
						{ (
							[
								[ -1, __( 'Previous post' ), previousIcon ],
								[ 1, __( 'Next post' ), nextIcon ],
							] as const
						 ).map( ( [ direction, label, icon ] ) => {
							const post = getNextContent( direction );
							return (
								<WCButton
									key={ direction }
									size="compact"
									icon={ icon }
									label={ label }
									accessibleWhenDisabled
									disabled={ ! post }
									onClick={ () => {
										if ( post ) {
											onChooseContent( post );
										}
									} }
								/>
							);
						} ) }
					</>
				) }
				{ optionGroups.length > 1 && (
					<CombineMenu
						groups={ optionGroups }
						onCombine={ onCombine }
					/>
				) }
				<Stack align="center" gap="xs">
					<WCButton
						size="compact"
						icon={ reset }
						label={ __( 'Smaller' ) }
						accessibleWhenDisabled
						disabled={ step === 0 }
						onClick={ () => onZoom( ZOOM_STEPS[ step - 1 ] ) }
					/>
					<Text className="editor-all-versions__zoom">
						{ sprintf(
							/* translators: %d: Size of a preview, in percent. */
							__( '%d%%' ),
							Math.round( scale * 100 )
						) }
					</Text>
					<WCButton
						size="compact"
						icon={ plus }
						label={ __( 'Larger' ) }
						accessibleWhenDisabled
						disabled={ step === ZOOM_STEPS.length - 1 }
						onClick={ () => onZoom( ZOOM_STEPS[ step + 1 ] ) }
					/>
				</Stack>
			</Stack>
		</Stack>
	);
}
