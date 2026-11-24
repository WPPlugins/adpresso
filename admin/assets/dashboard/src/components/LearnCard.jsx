import {useEffect, useState} from '@wordpress/element';
import {__, sprintf} from '@wordpress/i18n';
import {ProBadge} from './Card';
import {fetchBlog} from '../utils';

const External = ( {href, children} ) => (
	<a href={href} target="_blank" rel="noopener noreferrer">
		{children}
		<span className="dashicons dashicons-external" aria-hidden="true"/>
		<span className="screen-reader-text"> {__( '(opens in a new tab)', 'adpresso' )}</span>
	</a>
);

/**
 * W8: tutorials for the site's state, what's new in this version, the latest blog posts.
 */
export const LearnCard = ( {learn, urls} ) => {
	const [blog, setBlog] = useState( {loading: true, items: [], error: false} );

	useEffect( () => {
		fetchBlog()
			.then( ( result ) => setBlog( {loading: false, items: result.items || [], error: !!result.error} ) )
			.catch( () => setBlog( {loading: false, items: [], error: true} ) );
	}, [] );

	return (
		<div className="adpresso-dash-learn">
			<div className="adpresso-dash-learn__col">
				<h3>{__( 'For you right now', 'adpresso' )}</h3>
				<ul className="adpresso-dash-links">
					{learn.tutorials.map( ( tutorial ) => (
						<li key={tutorial.url}>
							<External href={tutorial.url}>{tutorial.title}</External>
							{tutorial.pro && <ProBadge/>}
						</li>
					) )}
					<li><External href={urls.manual}>{__( 'Manual', 'adpresso' )}</External></li>
				</ul>
			</div>

			{learn.whatsNew.items.length > 0 && (
				<div className="adpresso-dash-learn__col">
					{/* translators: %s: version number */}
					<h3>{sprintf( __( 'What\'s new in %s', 'adpresso' ), learn.whatsNew.version )}</h3>
					<ul className="adpresso-dash-bullets">
						{learn.whatsNew.items.map( ( item ) => <li key={item}>{item}</li> )}
					</ul>
				</div>
			)}

			<div className="adpresso-dash-learn__col">
				<h3>{__( 'From the AdPresso blog', 'adpresso' )}</h3>
				{blog.loading && <p className="adpresso-dash-text adpresso-dash-muted">{__( 'Loading posts…', 'adpresso' )}</p>}
				{!blog.loading && ( blog.error || !blog.items.length ) && (
					<p className="adpresso-dash-text adpresso-dash-muted">
						{__( 'Blog posts can\'t be loaded right now.', 'adpresso' )} <External href={urls.blog}>{__( 'Visit the blog', 'adpresso' )}</External>
					</p>
				)}
				{!blog.loading && blog.items.length > 0 && (
					<ul className="adpresso-dash-links">
						{blog.items.map( ( post ) => (
							<li key={post.url}>
								<External href={post.url}>{post.title}</External>
								<span className="adpresso-dash-muted">{post.date}</span>
							</li>
						) )}
						<li><External href={urls.blog}>{__( 'All blog posts', 'adpresso' )}</External></li>
					</ul>
				)}
			</div>
		</div>
	);
};
